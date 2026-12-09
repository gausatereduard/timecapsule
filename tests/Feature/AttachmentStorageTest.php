<?php

namespace Tests\Feature;

use App\Models\Capsule;
use App\Models\User;
use App\Services\CapsuleStorage;
use App\Services\UploadLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AttachmentStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'pgsql') {
            $this->markTestSkipped('The application migrations and capsule opener require a PostgreSQL test database.');
        }
    }

    public function test_only_new_attachments_need_the_limit_and_an_exact_size_pdf_is_stored(): void
    {
        config(['app.key' => random_bytes(32), 'timecapsule.mail_delay_seconds' => 0]);
        $this->actingAs(User::create(['email' => 'owner@example.test', 'password_hash' => '!']));
        $form = ['title' => 'With a note', 'message' => 'See you later', 'open_at' => now()->addDay()->format('Y-m-d\TH:i'), 'is_public' => '1'];
        $limit = $this->mock(UploadLimit::class);
        $limit->shouldReceive('megabytes')->twice()->andReturn(2);
        $storage = $this->mock(CapsuleStorage::class);
        $storage->shouldReceive('save')->once()->andReturn('stored.pdf');
        $tooLarge = UploadedFile::fake()->createWithContent('large.pdf', str_pad('%PDF-1.4', 2 * 1024 * 1024 + 1));
        $this->post('/capsules', $form + ['attachment' => $tooLarge])->assertUnprocessable()
            ->assertSee('File must be at most 2 MB.')->assertSee('up to 2 MB.');
        $this->assertDatabaseCount('capsules', 0);
        $pdf = UploadedFile::fake()->createWithContent('note.pdf', str_pad('%PDF-1.4', 2 * 1024 * 1024));
        $this->post('/capsules', $form + ['attachment' => $pdf])->assertRedirect();
        $capsule = Capsule::sole();
        $this->assertSame('stored.pdf', $capsule->file_path);
        $this->assertSame('application/pdf', $capsule->file_mime);
        $this->assertSame('note.pdf', $capsule->file_name);

        $this->post('/capsules', array_merge($form, ['title' => 'Just text']))->assertRedirect();
        $this->assertDatabaseHas('capsules', ['title' => 'Just text', 'file_path' => null]);
        $this->get("/capsules/{$capsule->id}/file")->assertForbidden();
        $capsule->update(['opened_at' => now()]);
        $this->get('/wall')->assertOk()->assertSee('With a note');
        $storage->shouldReceive('stream')->once()->with('stored.pdf', 'note.pdf', 'application/pdf', false)
            ->andReturn(redirect()->away('https://example.test/stored.pdf'));
        $this->get("/capsules/{$capsule->id}/file")->assertRedirect('https://example.test/stored.pdf');
    }
}
