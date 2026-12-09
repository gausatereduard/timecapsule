<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UploadLimit;
use Aws\Ssm\SsmClient;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AttachmentFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => random_bytes(32), 'timecapsule.events_topic_arn' => 'test-topic']);
        $this->actingAs(new User(['email' => 'owner@example.test']));
    }

    public function test_unset_parameter_preserves_local_form_hint_and_byte_limit(): void
    {
        config(['timecapsule.upload_limit_parameter' => '', 'timecapsule.max_upload_mb' => 7]);
        $this->mock(SsmClient::class)->shouldNotReceive('getParameter');
        $this->get('/capsules/new')->assertOk()->assertSee('up to 7 MB.');
        $pdf = UploadedFile::fake()->createWithContent('note.pdf', str_pad('%PDF-1.4', 7 * 1024 * 1024 + 1));
        $this->post('/capsules', ['attachment' => $pdf])->assertUnprocessable()
            ->assertSee('File must be at most 7 MB.')->assertSee('up to 7 MB.');
    }

    public function test_failed_upload_uses_one_lookup_and_preserves_other_fields(): void
    {
        $this->mock(UploadLimit::class)->shouldReceive('megabytes')->once()->andReturnNull();
        $this->post('/capsules', [
            'title' => 'Keep this title', 'message' => 'Keep this message',
            'is_public' => '1', 'recipient_email' => 'recipient@example.test',
            'open_at' => '2038-12-12T10:10', 'attachment' => UploadedFile::fake()->create('note.pdf'),
        ])->assertUnprocessable()->assertSee('Your attachment could not be accepted.')
            ->assertSee('Attachments are temporarily unavailable.')->assertSee('disabled')
            ->assertSee('Keep this title')->assertSee('Keep this message')->assertSee('recipient@example.test')
            ->assertSee('2038-12-12T10:10')->assertSee('value="1" checked', false);
    }

    public function test_size_limit_does_not_override_php_upload_errors_or_allow_unrecognized_content(): void
    {
        $this->mock(UploadLimit::class)->shouldReceive('megabytes')->twice()->andReturn(2);
        $tooLarge = new UploadedFile('', 'note.pdf', null, UPLOAD_ERR_INI_SIZE, true);
        $this->post('/capsules', ['attachment' => $tooLarge])->assertUnprocessable()->assertSee('File must be at most 2 MB.');

        $plainText = UploadedFile::fake()->createWithContent('pretend.pdf', 'ordinary text');
        $renamed = new UploadedFile($plainText->getPathname(), 'pretend.pdf', 'application/pdf', null, true);
        $this->post('/capsules', ['attachment' => $renamed])->assertUnprocessable()->assertSee('File must be JPG, PNG, GIF, WEBP or PDF.');
    }

    public function test_unavailable_limit_is_shown_on_get_and_on_invalid_text_only_post(): void
    {
        $this->mock(UploadLimit::class)->shouldReceive('megabytes')->twice()->andReturnNull();
        $this->get('/capsules/new')->assertOk()->assertSee('You can still seal a text-only capsule.');
        $this->post('/capsules', [])->assertUnprocessable()->assertSee('Enter a title.')
            ->assertSee('You can still seal a text-only capsule.')->assertDontSee('Your attachment could not be accepted.');
    }
}
