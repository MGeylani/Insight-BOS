<?php

namespace App\Services\Portal;

use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Tasks\Access;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Client portal accounts: a guest user (users.is_guest) tied to one client and one of its contacts.
 * The agency opens the account from the client's page; the "set your password" link is emailed to the person
 * (and shown, to copy by hand if the mail does not arrive). Login lands on /portal; guest restrictions still apply.
 */
class PortalAccounts
{
    /** Open (or re-open) the portal for a contact. @return array{user: User, link: string, mailed: bool} */
    public static function invite(Client $client, Contact $contact, User $by, ?string $email = null): array
    {
        abort_unless((int) $contact->client_id === $client->id, 404);
        $email = Str::lower(trim((string) ($email ?: $contact->email)));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'أضف بريداً صحيحاً لجهة الاتصال أولاً؛ هو اسم الدخول إلى البوابة.']);
        }
        $user = User::withTrashed()->where('email', $email)->first();
        if ($user && ! $user->is_guest) {
            throw ValidationException::withMessages(['email' => 'هذا البريد لعضو في فريق Insight Media.']);
        }
        if ($user && $user->client_id !== null && (int) $user->client_id !== $client->id) {
            throw ValidationException::withMessages(['email' => 'هذا البريد مربوط ببوابة عميل آخر.']);
        }
        if ($user?->trashed()) {
            $user->restore();
        }
        $user ??= new User(['name' => $contact->name, 'email' => $email, 'password' => Str::random(40)]);
        $user->is_active = true;
        $user->forceFill(['is_guest' => true, 'client_id' => $client->id, 'contact_id' => $contact->id])->save();
        $user->syncPermissions(Access::GUEST_PERMISSIONS);
        if ($contact->email === null || $contact->email === '') {
            $contact->update(['email' => $email]);
        }
        ActivityLogger::log('crm.portal_invited', $client, "فتح بوابة العميل لـ {$contact->name} ({$email})", ['user_id' => $user->id, 'by' => $by->id]);

        $r = \App\Services\Mail\AccountMail::invite($user, 'portal', $by, $client->name);

        return ['user' => $user, 'link' => $r['link'], 'mailed' => $r['mail'] !== null];
    }

    public static function setActive(User $user, bool $active): void
    {
        abort_unless($user->isPortal(), 404);
        $user->forceFill(['is_active' => $active])->save();
        ActivityLogger::log($active ? 'crm.portal_enabled' : 'crm.portal_disabled', $user->portalClient,
            ($active ? 'إعادة تفعيل' : 'إيقاف')." دخول {$user->name} إلى بوابة العميل");
    }

    /** @return list<array<string, mixed>> */
    public static function forClient(Client $client): array
    {
        return User::where('client_id', $client->id)->where('is_guest', true)->orderBy('name')->get()
            ->map(fn (User $u) => [
                ...$u->only('id', 'name', 'email', 'is_active', 'contact_id'),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
            ])->all();
    }
}
