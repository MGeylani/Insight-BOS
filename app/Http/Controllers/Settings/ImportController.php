<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Import\Importer;
use App\Support\SheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import from Excel / CSV (settings.manage): pick a type, download its template, upload the filled file,
 * review every row (ready / already exists / error), then confirm. The parsed preview is kept on the server
 * for an hour under a random token tied to the person who uploaded it.
 */
class ImportController extends Controller
{
    private const DIR = 'imports';

    public function index(Request $request): Response
    {
        $token = (string) $request->query('preview');
        $preview = $token !== '' ? $this->load($request, $token) : null;

        return Inertia::render('settings/Import', [
            'types' => collect(Importer::TYPES)->map(fn ($label, $key) => [
                'key' => $key, 'label' => $label,
                'columns' => collect(Importer::columns($key))->map(fn ($c, $k) => ['key' => $k, 'label' => $c[0], 'required' => $c[1]])->values(),
            ])->values(),
            'preview' => $preview ? [...$preview, 'token' => $token, 'rows' => collect($preview['rows'])->map(fn ($r) => collect($r)->except('data')->all())->all()] : null,
            'maxRows' => SheetReader::MAX_ROWS,
            'result' => $request->session()->get('import_result'),
        ]);
    }

    public function template(string $type): BinaryFileResponse
    {
        abort_unless(isset(Importer::TYPES[$type]), 404);

        return response()->download(Importer::template($type), "bos-import-$type.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Read the file and keep its preview; nothing is saved to the records yet. */
    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Importer::TYPES))],
            'file' => ['required', 'file', 'max:5120'],
        ], ['file.max' => 'حجم الملف أكبر من 5 ميغابايت.']);
        $file = $data['file'];
        $sheet = SheetReader::read($file->getRealPath(), $file->getClientOriginalExtension());
        if (count($sheet) < 2) {
            return back()->withErrors(['file' => 'الملف لا يحوي صفوف بيانات تحت صف العناوين.']);
        }
        $preview = Importer::preview($data['type'], $sheet);
        $this->sweep();
        $token = (string) Str::uuid();
        Storage::disk('local')->put(self::DIR."/$token.json", json_encode(['user_id' => $request->user()->id, 'file' => $file->getClientOriginalName(), 'preview' => $preview], JSON_UNESCAPED_UNICODE));

        return redirect("/settings/import?preview=$token");
    }

    /** Create the rows marked ready in the stored preview. */
    public function run(Request $request): RedirectResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'uuid']])['token'];
        $preview = $this->load($request, $token);
        abort_unless($preview, 404);
        $result = Importer::run($preview, $request->user());
        Storage::disk('local')->delete(self::DIR."/$token.json");

        return redirect('/settings/import')->with('import_result', $result + ['type' => Importer::TYPES[$preview['type']]])
            ->with($result['failed'] ? 'error' : 'success', "أُنشئ {$result['created']} سجل".($result['failed'] ? '، وفشل '.count($result['failed']).' (التفاصيل أدناه).' : '.'));
    }

    /** @return array<string, mixed>|null the stored preview, only for the person who uploaded it */
    private function load(Request $request, string $token): ?array
    {
        if (! Str::isUuid($token) || ! Storage::disk('local')->exists(self::DIR."/$token.json")) {
            return null;
        }
        $stored = json_decode((string) Storage::disk('local')->get(self::DIR."/$token.json"), true);
        if (! is_array($stored) || (int) ($stored['user_id'] ?? 0) !== $request->user()->id) {
            return null;
        }

        return $stored['preview'] + ['file' => $stored['file'] ?? ''];
    }

    /** Previews older than an hour are dropped. */
    private function sweep(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::DIR) as $f) {
            if ($disk->lastModified($f) < now()->subHour()->getTimestamp()) {
                $disk->delete($f);
            }
        }
    }
}
