<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\User;
use Database\Seeders\AssetCategorySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssetTest extends TestCase
{
    use RefreshDatabase;

    private AssetCategory $cameras;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, AssetCategorySeeder::class]);
        $this->cameras = AssetCategory::where('name', 'كاميرات')->first(); // 48 months
        $this->travelTo(Carbon::parse('2026-12-15 10:00'));
    }

    private function manager(): User
    {
        return $this->userWith(array_fill_keys(['assets.view', 'assets.create', 'assets.edit', 'assets.assign', 'assets.delete'], 'all'));
    }

    private function camera(User $by, array $attrs = []): Asset
    {
        $this->actingAs($by)->post('/assets', $attrs + [
            'name' => 'Sony A7 IV', 'asset_category_id' => $this->cameras->id, 'serial' => 'SN123', 'purchase_date' => '2025-12-15',
            'cost' => 2400, 'currency' => 'USD', 'condition' => 'new',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Asset::latest('id')->first();
    }

    public function test_register_with_tag_and_straight_line_book_value(): void
    {
        $a = $this->camera($this->manager());
        $this->assertSame('AST-0001', $a->tag);
        $this->assertSame('available', $a->status);
        // 12 of 48 months elapsed: 2400 − 2400 × 12/48 = 1800.
        $this->assertSame(1800.0, $a->bookValue());
        $this->assertSame(0.0, $a->bookValue(Carbon::parse('2030-01-01')));

        $this->cameras->update(['salvage_percent' => 10]);
        $this->assertSame(1860.0, $a->fresh()->bookValue()); // salvage 240: 2400 − 2160 × 12/48
        $this->assertSame(240.0, $a->fresh()->bookValue(Carbon::parse('2031-01-01')));

        $this->get('/assets/tag/ast-0001')->assertRedirect("/assets/{$a->id}");
        $this->get("/assets/{$a->id}")->assertInertia(fn (Assert $p) => $p->component('assets/Show')->where('asset.monthly', 45)->where('asset.life_months', 48));
    }

    public function test_foreign_currency_locks_the_purchase_rate(): void
    {
        $m = $this->manager();
        $this->actingAs($m)->post('/assets', ['name' => 'Laptop', 'cost' => 34000, 'currency' => 'TRY', 'condition' => 'new', 'purchase_date' => '2026-12-01'])->assertSessionHasErrors('currency');
        ExchangeRate::create(['currency_code' => 'TRY', 'date' => '2026-11-30', 'rate' => 34]);
        $a = $this->camera($m, ['name' => 'Laptop', 'cost' => 34000, 'currency' => 'TRY', 'purchase_date' => '2026-12-01', 'asset_category_id' => null]);
        $this->assertSame(1000.0, $a->toUsd((float) $a->cost));
        $this->assertSame(34000.0, $a->bookValue()); // no category = not depreciated
    }

    public function test_custody_assign_transfer_receive_and_history(): void
    {
        $m = $this->manager();
        $a = $this->camera($m);
        $sara = User::factory()->create();
        $omar = User::factory()->create();

        $this->actingAs($m)->post("/assets/{$a->id}/assign", ['user_id' => $sara->id, 'condition' => 'new', 'note' => 'مع بطاريتين'])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('assigned', $a->status);
        $this->assertSame($sara->id, $a->holder_id);
        $this->assertSame('assets.assigned', $sara->notifications()->first()->data['kind']);
        $this->post("/assets/{$a->id}/assign", ['user_id' => $sara->id, 'condition' => 'new'])->assertSessionHasErrors('user_id');

        // The holder opens the asset (scanning the QR) without assets.view, read-only.
        $this->actingAs($sara)->get("/assets/{$a->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.assign', false)->where('files', null));
        $this->actingAs($omar)->get("/assets/{$a->id}")->assertForbidden();

        $this->actingAs($m)->post("/assets/{$a->id}/assign", ['user_id' => $omar->id, 'condition' => 'good'])->assertSessionHasNoErrors();
        $this->assertSame($omar->id, $a->fresh()->holder_id);
        $this->post("/assets/{$a->id}/receive", ['condition' => 'damaged', 'note' => 'كسر في الشاشة', 'maintenance' => true])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('maintenance', $a->status);
        $this->assertNull($a->holder_id);
        $this->post("/assets/{$a->id}/assign", ['user_id' => $sara->id, 'condition' => 'good'])->assertSessionHasErrors('user_id');
        $this->post("/assets/{$a->id}/maintenance", ['on' => false]);
        $this->assertSame('available', $a->fresh()->status);

        $history = $a->assignments()->get();
        $this->assertCount(2, $history);
        $this->assertSame('damaged', $history->first()->condition_in);
        $this->assertNotNull($history->last()->returned_at);
    }

    public function test_dispose_freezes_value_and_hr_profile_shows_custody(): void
    {
        $m = $this->manager();
        $a = $this->camera($m);
        $u = User::factory()->create();
        $this->actingAs($m)->post("/assets/{$a->id}/assign", ['user_id' => $u->id, 'condition' => 'new']);

        $hr = $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all']);
        $e = Employee::for($u);
        $this->actingAs($hr)->get("/hr/employees/{$e->id}")->assertInertia(fn (Assert $p) => $p->where('employee.assets.0.tag', 'AST-0001'));

        $this->actingAs($m)->post("/assets/{$a->id}/dispose", ['date' => '2026-06-15', 'method' => 'sold', 'value' => 1500])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('disposed', $a->status);
        $this->assertNull($a->holder_id);
        $this->assertNotNull($a->assignments()->first()->returned_at);
        $this->assertSame(2100.0, $a->bookValue(Carbon::parse('2030-01-01'))); // frozen at June 2026 (6 months)
        $this->post("/assets/{$a->id}/assign", ['user_id' => $u->id, 'condition' => 'good'])->assertSessionHasErrors('user_id');
        $this->get('/assets')->assertInertia(fn (Assert $p) => $p->where('assets', [])->where('summary.count', 0));
        $this->get('/assets?status=disposed')->assertInertia(fn (Assert $p) => $p->where('assets.0.id', $a->id));
        $this->post("/assets/{$a->id}/undispose")->assertRedirect();
        $this->assertSame('available', $a->fresh()->status);
    }

    public function test_permissions_scopes_and_categories(): void
    {
        $m = $this->manager();
        $a = $this->camera($m);
        $other = $this->camera($m, ['name' => 'Canon R6']);
        $own = $this->userWith(['assets.view' => 'own']);
        $this->actingAs($m)->post("/assets/{$a->id}/assign", ['user_id' => $own->id, 'condition' => 'new']);

        $this->actingAs($own)->get('/assets')->assertInertia(fn (Assert $p) => $p->where('assets', fn ($rows) => collect($rows)->pluck('id')->all() === [$a->id]));
        $this->actingAs($own)->get("/assets/{$other->id}")->assertForbidden();
        $this->actingAs($own)->post('/assets', ['name' => 'x', 'cost' => 1, 'currency' => 'USD', 'condition' => 'new'])->assertForbidden();
        $this->actingAs($own)->post("/assets/{$other->id}/assign", ['user_id' => $own->id, 'condition' => 'new'])->assertForbidden();

        $this->actingAs($m)->post('/assets/categories', ['name' => 'طائرات درون', 'useful_life_months' => 36])->assertSessionHasNoErrors();
        $this->delete("/assets/categories/{$this->cameras->id}")->assertSessionHas('error');
        $this->get('/assets/labels?ids[]='.$a->id)->assertInertia(fn (Assert $p) => $p->component('assets/Labels')->where('assets.0.tag', 'AST-0001'));
    }
}
