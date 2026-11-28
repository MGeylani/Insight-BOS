<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Client;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Services\Comms\Chat;
use App\Services\Tasks\TaskLists;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class]);
    }

    private function staff(array $extra = []): User
    {
        return $this->userWith(['comms.view' => 'all'] + $extra);
    }

    /** @return array<string, mixed> */
    private function doc(string $text, array $mentions = []): array
    {
        $content = [['type' => 'text', 'text' => $text]];
        foreach ($mentions as $u) {
            $content[] = ['type' => 'mention', 'attrs' => ['id' => (string) $u->id, 'label' => $u->name]];
        }

        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => $content]]];
    }

    private function send(User $u, Channel $c, string $text, array $extra = []): array
    {
        return $this->actingAs($u)->postJson("/chat/{$c->id}/messages", ['body' => $this->doc($text, $extra['mentions'] ?? [])] + $extra)
            ->assertOk()->json('message');
    }

    public function test_general_department_and_project_channels_follow_their_people(): void
    {
        $sara = $this->staff();
        $omar = $this->staff();
        $noChat = $this->userWith(['tasks.view' => 'all']);
        $guest = $this->staff();
        $guest->forceFill(['is_guest' => true])->save();

        $design = Department::create(['name' => 'التصميم', 'head_id' => $sara->id]);
        Employee::for($omar)->update(['department_id' => $design->id]);
        $project = Project::factory()->create(['name' => 'STK Fuarı', 'manager_id' => $sara->id]);
        $project->members()->attach($omar->id, ['role' => 'مصمم']);
        Project::factory()->create(['status' => 'completed']); // ended before chat: no channel

        Chat::syncAuto(true);
        $general = Channel::where('type', 'general')->first();
        $this->assertEqualsCanonicalizing([$sara->id, $omar->id], $general->members()->pluck('users.id')->all());
        $dept = Channel::where('type', 'department')->first();
        $this->assertSame('التصميم', $dept->name);
        $this->assertEqualsCanonicalizing([$sara->id, $omar->id], $dept->members()->pluck('users.id')->all());
        $this->assertSame(1, Channel::where('type', 'project')->count());
        $pc = Channel::where('type', 'project')->first();
        $this->assertEqualsCanonicalizing([$sara->id, $omar->id], $pc->members()->pluck('users.id')->all());

        // Leaving the project removes the member; completing the project archives the channel.
        $project->members()->detach($omar->id);
        $project->update(['status' => 'completed']);
        Chat::syncAuto(true);
        $pc->refresh();
        $this->assertNotNull($pc->archived_at);
        $this->assertSame([$sara->id], $pc->members()->pluck('users.id')->all());
        $this->actingAs($sara)->postJson("/chat/{$pc->id}/messages", ['body' => $this->doc('مرحبا')])->assertUnprocessable();

        // Neither people without chat access nor guests get in.
        $this->actingAs($noChat)->get('/chat')->assertForbidden();
        $this->actingAs($guest)->get("/chat/{$general->id}")->assertForbidden();
        $this->actingAs($omar)->get('/chat')->assertRedirect("/chat/{$general->id}");
        $this->actingAs($omar)->get("/chat/{$pc->id}")->assertForbidden();
    }

    public function test_private_channels_and_direct_messages_are_for_members_only(): void
    {
        $admin = $this->admin();
        $sara = $this->staff();
        $omar = $this->staff();
        $lina = $this->staff();

        $this->actingAs($sara)->post('/chat/channels', ['name' => 'عروض ULFED', 'type' => 'private', 'members' => [$omar->id]])->assertRedirect();
        $c = Channel::where('name', 'عروض ULFED')->first();
        $this->assertTrue(Chat::canManage($sara, $c));
        $this->assertFalse(Chat::canManage($omar, $c));
        $this->send($omar, $c, 'سري');
        $this->actingAs($lina)->get("/chat/{$c->id}")->assertForbidden();
        $this->actingAs($admin)->get("/chat/{$c->id}")->assertForbidden(); // not even the super admin
        $this->actingAs($lina)->getJson('/chat/search?q=سري')->assertJsonCount(0, 'results');
        $this->actingAs($omar)->getJson('/chat/search?q=سري')->assertJsonCount(1, 'results');
        $this->actingAs($sara)->post('/chat/channels', ['name' => 'عروض ULFED', 'type' => 'public'])->assertSessionHasErrors('name');

        // Members are managed by the channel's admins only.
        $this->actingAs($omar)->post("/chat/{$c->id}/members", ['ids' => [$lina->id]])->assertForbidden();
        $this->actingAs($sara)->post("/chat/{$c->id}/members", ['ids' => [$lina->id]])->assertRedirect();
        $this->actingAs($lina)->get("/chat/{$c->id}")->assertOk();
        $this->actingAs($sara)->post("/chat/{$c->id}/leave")->assertRedirect('/chat');
        $this->assertTrue(ChannelMember::where('channel_id', $c->id)->where('is_admin', true)->exists()); // someone took over

        // Direct messages: one channel per pair, readable by the two only.
        $this->actingAs($sara)->post("/chat/dm/{$omar->id}")->assertRedirect();
        $this->actingAs($omar)->post("/chat/dm/{$sara->id}")->assertRedirect();
        $this->assertSame(1, Channel::where('type', 'dm')->count());
        $dm = Channel::where('type', 'dm')->first();
        $this->assertSame($omar->name, $dm->label($sara));
        $this->send($sara, $dm, 'هل انتهى التصميم؟');
        $this->send($sara, $dm, 'أنتظرك');
        $this->assertSame(1, $omar->notifications()->where('data->kind', 'chat.dm')->count()); // one per unread burst
        $this->actingAs($lina)->get("/chat/{$dm->id}")->assertForbidden();
        $this->actingAs($lina)->post("/chat/dm/{$this->userWith()->id}")->assertSessionHasErrors('user');
    }

    public function test_unread_counts_mentions_threads_and_read_state(): void
    {
        $sara = $this->staff();
        $omar = $this->staff();
        $lina = $this->staff();
        Chat::syncAuto(true);
        $general = Channel::where('type', 'general')->first();

        $first = $this->send($sara, $general, 'صباح الخير');
        $this->send($sara, $general, 'اجتماع الساعة 11', ['mentions' => [$omar]]);
        $this->assertSame(2, Chat::unreadTotal($omar));
        $this->assertSame(0, Chat::unreadTotal($sara)); // own messages are read
        $this->assertSame(1, $omar->notifications()->where('data->kind', 'chat.mention')->count());
        $this->assertSame(0, $lina->notifications()->count());
        $this->actingAs($omar)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('chat_unread', 2));

        // Muting hides the badge but not mentions.
        $this->actingAs($lina)->post("/chat/{$general->id}/mute", ['muted' => true]);
        $this->assertSame(0, Chat::unreadTotal($lina));

        // Opening the channel reads it and clears its mention.
        $this->actingAs($omar)->get("/chat/{$general->id}")->assertInertia(fn (Assert $p) => $p->component('comms/Chat')->has('messages', 2)->where('channel.is_member', true));
        $this->assertSame(0, Chat::unreadTotal($omar));
        $this->assertSame(0, $omar->unreadNotifications()->count());

        // Thread replies: the root's author and earlier repliers hear about it once per unread thread; replies do not count as channel unread.
        $this->send($omar, $general, 'تمام', ['parent_id' => $first['id']]);
        $this->send($lina, $general, 'وأنا', ['parent_id' => $first['id']]);
        $this->assertSame(1, $sara->notifications()->where('data->kind', 'chat.reply')->count());
        $this->assertSame(1, $omar->notifications()->where('data->kind', 'chat.reply')->count());
        $this->assertSame(0, Chat::unreadTotal($sara));
        $reply = $this->send($sara, $general, 'رد على رد', ['parent_id' => Message::where('user_id', $lina->id)->value('id')]);
        $this->assertSame($first['id'], $reply['parent_id']); // joins the root's thread
        $this->actingAs($sara)->getJson("/chat/messages/{$first['id']}/thread")->assertJsonCount(3, 'replies')->assertJsonPath('root.reply_count', 3);
        $this->assertSame(0, $sara->unreadNotifications()->where('data->kind', 'chat.reply')->count());

        // Polling returns new and changed messages since the last check.
        $this->travel(5)->seconds();
        $since = now()->toIso8601String();
        $this->travel(5)->seconds();
        $this->send($omar, $general, 'جديد');
        $this->actingAs($sara)->getJson("/chat/{$general->id}/poll?after={$reply['id']}&since=".urlencode($since))
            ->assertOk()->assertJsonCount(1, 'messages')->assertJsonPath('total', 1);
    }

    public function test_edit_delete_react_and_files(): void
    {
        $sara = $this->staff();
        $omar = $this->staff();
        $lina = $this->staff();
        $this->actingAs($sara)->post('/chat/channels', ['name' => 'المعرض', 'type' => 'public']);
        $c = Channel::where('name', 'المعرض')->first();
        $m = $this->send($sara, $c, 'النسخة الأولى');

        $this->actingAs($omar)->patchJson("/chat/messages/{$m['id']}", ['body' => $this->doc('تعديل')])->assertForbidden();
        $this->actingAs($sara)->patchJson("/chat/messages/{$m['id']}", ['body' => $this->doc('النسخة الثانية', [$lina])])->assertOk()->assertJsonPath('message.edited', true);
        $this->assertSame(1, $lina->notifications()->where('data->kind', 'chat.mention')->count()); // newly mentioned on edit
        $this->assertSame('النسخة الثانية@'.$lina->name, Message::find($m['id'])->body_text);

        $this->actingAs($omar)->postJson("/chat/messages/{$m['id']}/react", ['emoji' => '👍'])->assertOk()->assertJsonPath('message.reactions.0.count', 1);
        $this->assertTrue(ChannelMember::where('channel_id', $c->id)->where('user_id', $omar->id)->doesntExist()); // reacting does not join
        $this->actingAs($lina)->postJson("/chat/messages/{$m['id']}/react", ['emoji' => '👍'])->assertJsonPath('message.reactions.0.count', 2);
        $this->actingAs($lina)->postJson("/chat/messages/{$m['id']}/react", ['emoji' => '👍'])->assertJsonPath('message.reactions.0.count', 1); // toggles
        $this->actingAs($lina)->postJson("/chat/messages/{$m['id']}/react", ['emoji' => '<script>'])->assertUnprocessable();

        // Writing in a public channel joins it.
        $this->send($omar, $c, 'معكم');
        $this->assertTrue(ChannelMember::where('channel_id', $c->id)->where('user_id', $omar->id)->exists());

        // Files: only the uploader's own files of this channel can be attached.
        $file = Attachment::create(['attachable_type' => 'channel', 'attachable_id' => $c->id, 'name' => 'brief.pdf', 'mime' => 'application/pdf', 'size' => 10, 'status' => 'uploaded', 'uploaded_by' => $sara->id]);
        $this->actingAs($omar)->postJson("/chat/{$c->id}/messages", ['body' => null, 'attachment_ids' => [$file->id]])->assertUnprocessable();
        $this->actingAs($sara)->postJson("/chat/{$c->id}/messages", ['body' => null, 'attachment_ids' => [$file->id]])->assertOk()->assertJsonPath('message.files.0.name', 'brief.pdf');
        $this->actingAs($sara)->postJson("/chat/{$c->id}/messages", ['body' => null])->assertUnprocessable();

        // Only the author or a channel manager deletes; deleted messages stay as a placeholder.
        $this->actingAs($lina)->deleteJson("/chat/messages/{$m['id']}")->assertForbidden();
        $own = $this->send($omar, $c, 'خطأ');
        $this->actingAs($sara)->deleteJson("/chat/messages/{$own['id']}")->assertOk()->assertJsonPath('message.deleted', true)->assertJsonPath('message.body', null);
    }

    public function test_message_becomes_a_task(): void
    {
        $sara = $this->staff(['tasks.view' => 'all', 'tasks.create' => 'all', 'tasks.edit' => 'all']);
        $omar = $this->staff();
        $list = TaskLists::create(Client::factory()->create(['name' => 'ULFED']), null, ['name' => 'المطبوعات'], null, false);
        Chat::syncAuto(true);
        $general = Channel::where('type', 'general')->first();
        $m = $this->send($omar, $general, 'نحتاج بروشور للمعرض');

        $this->actingAs($omar)->post("/chat/messages/{$m['id']}/task", ['title' => 'بروشور', 'task_list_id' => $list->id])->assertForbidden();
        $this->actingAs($sara)->getJson('/chat/task-lists')->assertOk()->assertJsonFragment(['id' => $list->id]);
        $this->actingAs($sara)->post("/chat/messages/{$m['id']}/task", ['title' => 'بروشور المعرض', 'task_list_id' => $list->id])->assertRedirect();
        $msg = Message::find($m['id']);
        $this->assertNotNull($msg->task_id);
        $this->assertStringContainsString('نحتاج بروشور للمعرض', $msg->task->description_text);
        $this->assertStringContainsString('من الدردشة', $msg->task->description_text);
        $this->actingAs($sara)->getJson("/chat/{$general->id}/poll?after=0")->assertJsonPath('messages.0.task.title', 'بروشور المعرض');
    }
}
