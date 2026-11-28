<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use App\Services\Comms\Announcements;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([NumberSequenceSeeder::class]);
    }

    private function doc(string $text): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    }

    private function publish(User $by, array $data): Announcement
    {
        $this->actingAs($by)->post('/announcements', $data + ['body' => $this->doc('نص'), 'kind' => 'news', 'audience' => 'all'])->assertSessionHasNoErrors()->assertRedirect();

        return Announcement::latest('id')->first();
    }

    public function test_audiences_decide_who_sees_and_hears(): void
    {
        $hr = $this->userWith(['comms.announce' => 'all']);
        $designer = $this->userWith();
        $writer = $this->userWith();
        $head = $this->userWith();
        $guest = $this->userWith();
        $guest->forceFill(['is_guest' => true])->save();
        $design = Department::create(['name' => 'التصميم', 'head_id' => $head->id]);
        Employee::for($designer)->update(['department_id' => $design->id]);
        $team = Team::create(['name' => 'فريق المعرض', 'leader_id' => $writer->id]);

        $all = $this->publish($hr, ['title' => 'إجازة عيد الميلاد']);
        $this->assertSame(1, $designer->notifications()->count());
        $this->assertSame(0, $guest->notifications()->count());
        $this->assertSame(0, $hr->notifications()->count()); // not the author

        $dept = $this->publish($hr, ['title' => 'معايير تصدير الملفات', 'audience' => 'departments', 'audience_ids' => [$design->id]]);
        $this->assertTrue(Announcements::canSee($designer, $dept));
        $this->assertTrue(Announcements::canSee($head, $dept)); // the head belongs to the department
        $this->assertFalse(Announcements::canSee($writer, $dept));
        $this->actingAs($writer)->get("/announcements/{$dept->id}")->assertForbidden();
        $this->actingAs($guest)->get("/announcements/{$all->id}")->assertForbidden();

        $teamA = $this->publish($hr, ['title' => 'موعد الشحن', 'audience' => 'teams', 'audience_ids' => [$team->id]]);
        $this->assertTrue(Announcements::canSee($writer, $teamA));
        $this->assertFalse(Announcements::canSee($designer, $teamA));
        $this->actingAs($hr)->post('/announcements', ['title' => 'x', 'kind' => 'news', 'audience' => 'users', 'audience_ids' => []])->assertSessionHasErrors('audience_ids');

        // Someone joining the department later sees its standing announcements.
        $newcomer = $this->userWith();
        Employee::for($newcomer)->update(['department_id' => $design->id]);
        $this->assertTrue(Announcements::canSee($newcomer, $dept));

        $this->actingAs($designer)->get('/announcements')->assertInertia(fn (Assert $p) => $p->component('comms/Announcements')->has('announcements', 2)->where('canAnnounce', false));
        $this->actingAs($designer)->post('/announcements', ['title' => 'x', 'kind' => 'news', 'audience' => 'all'])->assertForbidden();
        $this->actingAs($designer)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('announcements_unread', 2));
        $this->actingAs($designer)->get("/announcements/{$all->id}")->assertOk();
        $this->assertSame(1, Announcements::unreadCount($designer));
        $this->assertSame(0, $designer->unreadNotifications()->where('data->announcement_id', $all->id)->count());
    }

    public function test_circulars_need_acknowledgement_and_can_be_tracked(): void
    {
        $hr = $this->userWith(['comms.announce' => 'own']);
        $boss = $this->userWith(['comms.announce' => 'all']);
        $sara = $this->userWith();
        $omar = $this->userWith();

        $c = $this->publish($hr, ['title' => 'سياسة استخدام المعدات', 'kind' => 'policy', 'requires_ack' => true, 'ack_due' => '2026-12-31', 'pinned' => true]);
        $this->actingAs($sara)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('pending_ack', 1)->where('pending_ack.0.title', 'سياسة استخدام المعدات'));
        $this->actingAs($sara)->post("/announcements/{$c->id}/acknowledge")->assertRedirect();
        $this->actingAs($sara)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('pending_ack', 0));

        // The author and announcers at scope all see who confirmed, and remind the rest (once a day).
        $this->actingAs($sara)->get("/announcements/{$c->id}")->assertInertia(fn (Assert $p) => $p->where('tracking', null)->where('announcement.acknowledged', true));
        $this->actingAs($boss)->get("/announcements/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('canManage', true)->where('announcement.stats.acknowledged', 2));
        $this->actingAs($hr)->post("/announcements/{$c->id}/remind")->assertRedirect();
        $this->assertSame(1, $omar->notifications()->where('data->kind', 'announcement.reminder')->count());
        $this->assertSame(0, $sara->notifications()->where('data->kind', 'announcement.reminder')->count());
        $this->actingAs($hr)->post("/announcements/{$c->id}/remind");
        $this->assertSame(1, $omar->notifications()->where('data->kind', 'announcement.reminder')->count());

        // Changing the text of a circular asks everyone to confirm again; another announcer (own scope) cannot edit it.
        $other = $this->userWith(['comms.announce' => 'own']);
        $this->actingAs($other)->put("/announcements/{$c->id}", ['title' => 'x', 'kind' => 'policy', 'audience' => 'all'])->assertForbidden();
        $this->actingAs($hr)->put("/announcements/{$c->id}", ['title' => 'سياسة استخدام المعدات (معدّلة)', 'body' => $this->doc('نص جديد'), 'kind' => 'policy', 'audience' => 'all', 'requires_ack' => true, 'pinned' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, Announcements::pendingAck($sara)->count());
        $this->assertSame(1, $sara->notifications()->where('data->kind', 'announcement.updated')->count());

        // Plain announcements cannot be "acknowledged"; deleting hides it.
        $news = $this->publish($hr, ['title' => 'خبر']);
        $this->actingAs($sara)->post("/announcements/{$news->id}/acknowledge")->assertSessionHasErrors('announcement');
        $this->actingAs($boss)->delete("/announcements/{$c->id}")->assertRedirect('/announcements');
        $this->assertSame(0, Announcements::pendingAck($sara)->count());
    }
}
