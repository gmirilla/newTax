<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicFileFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_uploaded_image_is_served_when_not_present_in_public_html(): void
    {
        $path = UploadedFile::fake()->image('p.jpg')->storeAs('storefront/1/5', 'p.jpg', 'public');

        $this->get('/storage/' . $path)->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public');
    }

    public function test_missing_file_is_404(): void
    {
        $this->get('/storage/storefront/1/nope.jpg')->assertNotFound();
    }

    public function test_other_folders_and_file_types_are_not_served(): void
    {
        Storage::disk('public')->put('backups/secret.jpg', 'x');
        Storage::disk('public')->put('storefront/1/notes.php', 'x');
        Storage::disk('public')->put('storefront/1/page.svg', '<svg/>');

        $this->get('/storage/backups/secret.jpg')->assertNotFound();
        $this->get('/storage/storefront/1/notes.php')->assertNotFound();
        $this->get('/storage/storefront/1/page.svg')->assertNotFound();
    }

    public function test_path_traversal_is_refused(): void
    {
        $this->get('/storage/storefront/..%2F..%2F.env')->assertNotFound();
        $this->get('/storage/storefront/../../.env.jpg')->assertNotFound();
    }
}
