<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\Mail\MailTexts;
use App\Services\Mail\Outbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** «نصوص الرسائل»: subject, title and body of every automatic or ready-made email. The branded template stays fixed. */
class MailTextController extends Controller
{
    public function index(): Response
    {
        $vars = (array) config('mail_texts.vars');
        $overrides = MailTexts::overrides();
        $messages = [];
        foreach (MailTexts::catalog() as $key => $m) {
            $messages[] = [
                'key' => $key,
                'group' => $m['group'],
                'label' => $m['label'],
                'hint' => $m['hint'] ?? null,
                'vars' => array_map(fn ($v) => ['name' => $v, 'label' => $vars[$v]['label'] ?? $v, 'sample' => MailTexts::samples($key)[$v] ?? ''], MailTexts::varsFor($key)),
                'defaults' => MailTexts::defaults($key),
                'texts' => MailTexts::get($key),
                'changed' => isset($overrides[$key]),
                'manual' => $m['group'] === 'manual',
            ];
        }

        return Inertia::render('settings/MailTexts', [
            'groups' => config('mail_texts.groups'),
            'messages' => $messages,
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless(MailTexts::exists($key), 404);
        $data = $this->validated($request);
        MailTexts::save($key, $data);
        $label = MailTexts::catalog()[$key]['label'];
        ActivityLogger::log('settings.mail_text', null, "تعديل نص الرسالة «{$label}»", ['key' => $key] + $data);
        $unknown = MailTexts::unknown($key, $data);

        return back()->with('success', $unknown
            ? "حُفظ نص «{$label}». تنبيه: هذه المتغيرات غير معروفة لهذه الرسالة وستُرسل كما كُتبت: ".implode('، ', array_map(fn ($v) => '{'.$v.'}', $unknown))
            : "حُفظ نص «{$label}».");
    }

    public function reset(string $key): RedirectResponse
    {
        abort_unless(MailTexts::exists($key), 404);
        MailTexts::reset($key);
        $label = MailTexts::catalog()[$key]['label'];
        ActivityLogger::log('settings.mail_text_reset', null, "استعادة النص الافتراضي للرسالة «{$label}»", ['key' => $key]);

        return back()->with('success', "استُعيد النص الافتراضي لـ «{$label}».");
    }

    /** The message as it would look with sample values (the real template). */
    public function preview(Request $request, string $key): JsonResponse
    {
        abort_unless(MailTexts::exists($key), 404);
        $data = $this->validated($request, preview: true);
        $c = MailTexts::compose($key, MailTexts::samples($key), $data);
        $parts = MailTexts::sampleParts($key);
        $m = array_filter([
            'subject' => $c['subject'],
            'title' => $c['title'],
            'lines' => $c['lines'],
            'items' => $parts['items'] ?? [],
            'button' => $parts['button'] ?? null,
            'after' => [...$c['after'], ...($parts['after'] ?? [])],
            'signature' => $parts['signature'] ?? null,
            'footer' => $parts['footer'] ?? null,
            'unsubscribe' => MailTexts::catalog()[$key]['group'] === 'clients' ? '#' : null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        return response()->json([
            'subject' => $c['subject'],
            'html' => str_replace('cid:logo', asset('images/logo-white.svg'), Outbox::render($m)),
            'unknown' => MailTexts::unknown($key, $data),
        ]);
    }

    /** @return array{subject: string, title: ?string, body: string} */
    private function validated(Request $request, bool $preview = false): array
    {
        return $request->validate([
            'subject' => [$preview ? 'nullable' : 'required', 'string', 'max:200'],
            'title' => ['nullable', 'string', 'max:200'],
            'body' => [$preview ? 'nullable' : 'required', 'string', 'max:5000'],
        ], [], ['subject' => 'الموضوع', 'title' => 'العنوان', 'body' => 'النص']);
    }
}
