<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Client;
use App\Models\StorageConnection;
use App\Models\User;
use App\Services\Storage\Attachments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A file's type is read by the server, and only pictures, video, audio and PDF open inside BOS. */
class AttachmentTypesTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const HTML = '<!DOCTYPE html><html><head><title>x</title></head><body><p>page</p></body></html>';

    private const SVG = '<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';

    private const SANDBOX = "default-src 'none'; style-src 'unsafe-inline'; sandbox";

    /** @var list<string> */
    private array $temp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::fake(fn (Request $r) => match ($r->method()) {
            'PROPFIND' => Http::response('<multistatus/>', 207),
            'MKCOL', 'PUT' => Http::response('', 201),
            'HEAD' => Http::response('', 404),
            'GET' => Http::response('file-bytes', 200),
            default => Http::response('', 204),
        });
        StorageConnection::create([
            'provider' => 'wd_mycloud', 'status' => 'connected', 'is_active' => true, 'root_folder_name' => 'Insight BOS',
            'max_upload_mb' => 5, 'credentials' => ['base_url' => 'https://nas.test/dav', 'username' => 'bos', 'password' => 'p'],
        ]);
    }

    protected function tearDown(): void
    {
        array_map(fn ($p) => @unlink($p), $this->temp);
        parent::tearDown();
    }

    /** A real upload: these bytes, under this name, with the type the browser claims for it. */
    private function upload(string $bytes, string $name, string $claimed): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bos-type-');
        file_put_contents($path, $bytes);
        $this->temp[] = $path;

        return new UploadedFile($path, $name, $claimed, null, true);
    }

    private function zip(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bos-zip-');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private function staff(): User
    {
        return $this->userWith(['crm.view' => 'all', 'crm.edit' => 'all']);
    }

    private function store(Client $client, User $u, UploadedFile $file): Attachment
    {
        $this->actingAs($u)->post('/attachments', ['type' => 'client', 'id' => $client->id, 'files' => [$file]])
            ->assertSessionHasNoErrors();

        return Attachment::latest('id')->first();
    }

    public function test_the_type_is_read_from_the_file_not_taken_from_the_browser(): void
    {
        $u = $this->staff();
        $client = Client::factory()->create();

        // A page sent as a picture is recorded as what it is, and is not treated as a picture anywhere.
        $page = $this->store($client, $u, $this->upload(self::HTML, 'photo.png', 'image/png'));
        $this->assertSame('text/html', $page->mime);
        $this->assertFalse($page->isProofable());

        // A picture stays a picture whatever the browser called it.
        $png = $this->store($client, $u, $this->upload(base64_decode(self::PNG), 'logo.png', 'text/html'));
        $this->assertSame('image/png', $png->mime);
        $this->assertTrue($png->isProofable());

        // Plain text named like a picture: the extension cannot make it one.
        $text = $this->store($client, $u, $this->upload('just some notes', 'notes.png', 'image/png'));
        $this->assertSame('text/plain', $text->mime);

        // An Office file reads as a zip: here the extension names it, so the storage service previews it properly.
        $docx = $this->store($client, $u, $this->upload($this->zip(), 'brief.docx', 'application/octet-stream'));
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $docx->mime);

        $svg = $this->store($client, $u, $this->upload(self::SVG, 'mark.svg', 'image/png'));
        $this->assertSame('image/svg+xml', $svg->mime);
    }

    public function test_only_pictures_video_audio_and_pdf_open_in_the_page(): void
    {
        $u = $this->staff();
        $client = Client::factory()->create();

        $png = $this->store($client, $u, $this->upload(base64_decode(self::PNG), 'logo.png', 'image/png'));
        $this->actingAs($u)->get("/attachments/{$png->id}/inline")->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeader('Content-Disposition', "inline; filename*=UTF-8''logo.png");

        // Anything else is a plain download, whichever way it is asked for.
        $page = $this->store($client, $u, $this->upload(self::HTML, 'photo.png', 'image/png'));
        foreach (["/attachments/{$page->id}/inline", "/attachments/{$page->id}/open"] as $url) {
            $this->actingAs($u)->get($url)->assertOk()
                ->assertHeader('Content-Type', 'application/octet-stream')
                ->assertHeader('Content-Disposition', "attachment; filename*=UTF-8''photo.png")
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Content-Security-Policy', self::SANDBOX);
        }

        // An SVG keeps its type (an <img> draws it) but never opens as a page.
        $svg = $this->store($client, $u, $this->upload(self::SVG, 'mark.svg', 'image/svg+xml'));
        $this->actingAs($u)->get("/attachments/{$svg->id}/inline")->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Disposition', "attachment; filename*=UTF-8''mark.svg")
            ->assertHeader('Content-Security-Policy', self::SANDBOX);

        // A PDF opens in the page, or downloads when asked to.
        $pdf = $this->store($client, $u, $this->upload("%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n", 'offer.pdf', 'application/pdf'));
        $this->assertSame('application/pdf', $pdf->mime);
        $this->actingAs($u)->get("/attachments/{$pdf->id}/open")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', "inline; filename*=UTF-8''offer.pdf")
            ->assertHeaderMissing('Content-Security-Policy');
        $this->actingAs($u)->get("/attachments/{$pdf->id}/open?download=1")->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename*=UTF-8''offer.pdf");
    }

    public function test_files_recorded_earlier_follow_the_same_rule(): void
    {
        $client = Client::factory()->create();
        $row = fn (string $mime) => Attachment::create([
            'attachable_type' => 'client', 'attachable_id' => $client->id, 'provider' => 'wd_mycloud',
            'name' => 'file.bin', 'size' => 10, 'mime' => $mime,
        ]);

        foreach (['text/html', 'TEXT/HTML; charset=utf-8', 'application/xhtml+xml', 'image/anything+xml', 'text/xml', 'application/javascript', ''] as $mime) {
            $h = Attachments::headers($row($mime));
            $this->assertSame('application/octet-stream', $h['Content-Type'], $mime);
            $this->assertStringStartsWith('attachment;', $h['Content-Disposition'], $mime);
            $this->assertSame(self::SANDBOX, $h['Content-Security-Policy'], $mime);
            $this->assertSame('nosniff', $h['X-Content-Type-Options'], $mime);
        }

        $h = Attachments::headers($row('Image/PNG; charset=binary'));
        $this->assertSame('image/png', $h['Content-Type']);
        $this->assertStringStartsWith('inline;', $h['Content-Disposition']);

        // The portal and review links stream through the same headers, also while the upload is still pending.
        Storage::disk('local')->put('attachment-uploads/pending', self::HTML);
        $pending = $row('text/html');
        $pending->forceFill(['status' => 'pending', 'temp_path' => 'attachment-uploads/pending'])->save();
        $response = Attachments::stream($pending);
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertSame(self::SANDBOX, $response->headers->get('Content-Security-Policy'));
    }
}
