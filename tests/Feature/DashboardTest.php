<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\User;
use App\Services\Dashboard\Widgets;
use App\Services\Tasks\TaskLists;
use App\Services\Tasks\Tasks;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, TaskSeeder::class, LeaveTypeSeeder::class]);
    }

    /** @return list<string> */
    private function keys(User $u): array
    {
        return array_column(array_filter(Widgets::layout($u), fn ($c) => ! $c['hidden']), 'key');
    }

    public function test_cards_follow_permissions_and_each_loads(): void
    {
        $employee = $this->userWith(['tasks.view' => 'assigned', 'tasks.create' => 'own', 'comms.view' => 'all']);
        $this->assertSame(['my_tasks', 'my_day', 'announcements', 'chat'], $this->keys($employee));

        $admin = $this->admin();
        $this->assertContains('finance', $this->keys($admin));
        $this->assertContains('utilization', $this->keys($admin));
        $this->assertNotContains('assets', $this->keys($admin)); // hidden by default

        // Some data so the cards have something to show.
        $list = TaskLists::create(Client::factory()->create(['name' => 'ULFED']), null, ['name' => 'المطبوعات'], null, false);
        Tasks::create($list, ['title' => 'بروشور المعرض', 'due_date' => today()->subDay()->toDateString(), 'assignees' => [$employee->id]], $admin);
        Project::factory()->create(['due_date' => today()->subDays(3), 'status' => 'active']);
        Opportunity::factory()->create(['stage' => 'proposal', 'amount' => 2000, 'currency' => 'USD', 'owner_id' => $admin->id]);

        foreach (Widgets::CARDS as $key => $card) {
            $this->assertIsArray(Widgets::data($admin, $key), "card $key");
        }
        $this->assertSame(1, Widgets::data($employee, 'my_tasks')['overdue']);
        $this->assertSame(1, Widgets::data($admin, 'projects')['late']);
        $this->assertNull(Widgets::data($employee, 'finance')); // not allowed

        // The page carries the layout; card data arrives as deferred props.
        $this->actingAs($employee)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->component('Dashboard')->has('layout', 4)->missing('w_my_tasks'));
        $this->actingAs($employee)->get('/dashboard', [
            'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Dashboard', 'X-Inertia-Partial-Data' => 'w_my_tasks',
            'X-Inertia-Version' => \Inertia\Inertia::getVersion(),
        ])->assertOk()->assertJsonPath('props.w_my_tasks.overdue', 1);
    }

    public function test_each_person_arranges_their_own_dashboard(): void
    {
        $u = $this->userWith(['tasks.view' => 'all', 'comms.view' => 'all']);
        $this->actingAs($u)->put('/dashboard/layout', ['order' => ['chat', 'announcements'], 'hidden' => ['my_day']])->assertRedirect();
        $layout = Widgets::layout($u->fresh());
        $this->assertSame(['chat', 'announcements', 'my_tasks', 'my_day'], array_column($layout, 'key'));
        $this->assertSame(['my_day'], array_column(array_filter($layout, fn ($c) => $c['hidden']), 'key'));
        $this->actingAs($u)->put('/dashboard/layout', ['order' => ['nope'], 'hidden' => []])->assertSessionHasErrors('order.0');
        $this->actingAs($u)->put('/dashboard/layout', ['order' => [], 'hidden' => [], 'reset' => true]);
        $this->assertNull($u->fresh()->dashboard_layout);
    }
}
