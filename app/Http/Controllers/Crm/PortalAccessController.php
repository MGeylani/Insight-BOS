<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use App\Services\Portal\PortalAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Opening the client portal for a client's contacts, from the client's page. */
class PortalAccessController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        $this->authorizeRecord($client, 'crm.edit');
        $data = $request->validate(['contact_id' => ['required', 'integer'], 'email' => ['nullable', 'email', 'max:190']]);
        $contact = Contact::where('client_id', $client->id)->findOrFail($data['contact_id']);
        $r = PortalAccounts::invite($client, $contact, $request->user(), $data['email'] ?? null);

        return back()->with('success', "فُتحت البوابة لـ {$r['user']->name}".($r['mailed'] ? " وأُرسل رابط تعيين كلمة المرور إلى {$r['user']->email}. الرابط أدناه احتياطاً." : '. أرسل له رابط تعيين كلمة المرور (صالح 3 أيام).'))->with('link', $r['link']);
    }

    public function active(Request $request, Client $client, User $user): RedirectResponse
    {
        $this->authorizeRecord($client, 'crm.edit');
        abort_unless((int) $user->client_id === $client->id, 404);
        PortalAccounts::setActive($user, $request->boolean('active'));

        return back()->with('success', $request->boolean('active') ? 'أُعيد تفعيل الدخول.' : 'أوقف الدخول إلى البوابة.');
    }

    public function link(Request $request, Client $client, User $user): RedirectResponse
    {
        $this->authorizeRecord($client, 'crm.edit');
        abort_unless((int) $user->client_id === $client->id && $user->is_active, 404);
        $r = \App\Services\Mail\AccountMail::invite($user, 'portal', $request->user(), $client->name);

        return back()->with('success', $r['mail'] ? "أُرسل رابط جديد لتعيين كلمة المرور إلى {$user->email} (صالح 3 أيام). الرابط أدناه احتياطاً." : 'رابط جديد لتعيين كلمة المرور (صالح 3 أيام).')->with('link', $r['link']);
    }
}
