<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ChannelMember;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 11: the accounts for the k6 load test (bos:load-users), on the test site only. */
class LoadUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_limited_accounts_and_removes_them(): void
    {
        $this->seed(TaskSeeder::class);
        $this->artisan('bos:load-users 3')->assertExitCode(1); // a password is required
        $this->artisan('bos:load-users 3 --password=LoadTest-2026')->assertExitCode(0);

        $users = User::where('email', 'like', 'load%@load.test')->get();
        $this->assertCount(3, $users);
        $u = $users->first();
        $this->assertTrue($u->hasPermission('tasks.create'));
        $this->assertFalse($u->hasPermission('finance.view'));
        $this->assertFalse(\App\Services\Auth\TwoFactor::required($u));
        $this->assertSame(3, ChannelMember::where('channel_id', Channel::where('type', 'general')->value('id'))->whereIn('user_id', $users->pluck('id'))->count());

        // They can sign in and work in tasks.
        $this->post('/login', ['email' => 'load1@load.test', 'password' => 'LoadTest-2026'])->assertRedirect('/dashboard');
        $list = \App\Services\Tasks\TaskLists::defaultFor(\App\Services\Tasks\TaskLists::internalClient(), null);
        $this->post('/tasks', ['title' => 'اختبار حمل', 'task_list_id' => $list->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Task::where('created_by', $u->id)->count());

        $this->artisan('bos:load-users --remove')->assertExitCode(0);
        $this->assertSame(0, User::where('email', 'like', 'load%@load.test')->count());
        $this->assertSame(0, Task::where('created_by', $u->id)->count());
    }

    public function test_refuses_the_production_domain(): void
    {
        config(['app.url' => 'https://bos.insightpromedia.com']);
        $this->artisan('bos:load-users 3 --password=LoadTest-2026')->assertExitCode(1);
        $this->assertSame(0, User::where('email', 'like', 'load%@load.test')->count());
    }
}
