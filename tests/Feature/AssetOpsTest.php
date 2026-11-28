<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetBooking;
use App\Models\AssetMaintenance;
use App\Models\ExchangeRate;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Assets\Assets;
use Database\Seeders\AssetCategorySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssetOpsTest extends TestCase
{
    use RefreshDatabase;

    private User $team;

    private Asset $camera;

    private Asset $lens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class, AssetCategorySeeder::class]);
        $this->travelTo(Carbon::parse('2026-12-15 10:00'));
        $this->team = $this->userWith(array_fill_keys(['assets.view', 'assets.create', 'assets.edit', 'assets.assign', 'assets.delete'], 'all'));
        $this->camera = Assets::create(['name' => 'Sony FX3', 'cost' => 3900, 'currency' => 'USD', 'condition' => 'new'], $this->team);
        $this->lens = Assets::create(['name' => 'Sony 24-70 GM', 'cost' => 2100, 'currency' => 'USD', 'condition' => 'new'], $this->team);
    }

    public function test_bookings_refuse_overlaps_and_kits_book_together(): void
    {
        $pm = $this->userWith(['assets.view' => 'own']);
        $this->actingAs($pm)->post('/assets/bookings', ['asset_ids' => [$this->camera->id], 'starts_at' => '2026-12-20 09:00', 'ends_at' => '2026-12-20 18:00', 'purpose' => 'تصوير STK'])->assertSessionHasNoErrors();
        $this->post('/assets/bookings', ['asset_ids' => [$this->camera->id], 'starts_at' => '2026-12-20 17:00', 'ends_at' => '2026-12-21 10:00'])->assertSessionHasErrors('starts_at');
        $this->post('/assets/bookings', ['asset_ids' => [$this->camera->id], 'starts_at' => '2026-12-20 18:00', 'ends_at' => '2026-12-20 20:00'])->assertSessionHasNoErrors(); // touching is fine
        $this->post('/assets/bookings', ['asset_ids' => [$this->camera->id], 'starts_at' => '2026-12-22 10:00', 'ends_at' => '2026-12-22 09:00'])->assertSessionHasErrors('ends_at');

        // Kit: the lens is free but the camera is not, so nothing is booked.
        $this->post('/assets/bookings', ['asset_ids' => [$this->lens->id, $this->camera->id], 'starts_at' => '2026-12-20 10:00', 'ends_at' => '2026-12-20 12:00'])->assertSessionHasErrors('starts_at');
        $this->assertSame(0, AssetBooking::where('asset_id', $this->lens->id)->count());
        $this->post('/assets/bookings', ['asset_ids' => [$this->lens->id, $this->camera->id], 'starts_at' => '2026-12-23 10:00', 'ends_at' => '2026-12-23 12:00'])->assertSessionHasNoErrors();
        $this->assertSame(1, AssetBooking::where('asset_id', $this->lens->id)->count());

        $this->get('/assets/bookings?month=2026-12')->assertInertia(fn (Assert $p) => $p->component('assets/Bookings')->has('bookings', 4)->where('bookings.0.can_cancel', true));
        $b = AssetBooking::first();
        $other = $this->userWith(['assets.view' => 'all']);
        $this->actingAs($other)->post("/assets/bookings/{$b->id}/cancel")->assertForbidden();
        $this->actingAs($pm)->post("/assets/bookings/{$b->id}/cancel")->assertRedirect();
        $this->post('/assets/bookings', ['asset_ids' => [$this->camera->id], 'starts_at' => '2026-12-20 10:00', 'ends_at' => '2026-12-20 12:00'])->assertSessionHasNoErrors();
        $this->actingAs($this->team)->get("/assets/{$this->camera->id}")->assertInertia(fn (Assert $p) => $p->has('bookings', 3));
    }

    public function test_recurring_maintenance_and_back_to_available(): void
    {
        Assets::setMaintenance($this->camera, true);
        $this->actingAs($this->team)->post('/assets/maintenance', ['asset_id' => $this->camera->id, 'type' => 'preventive', 'title' => 'تنظيف الحساس', 'scheduled_on' => '2026-12-16', 'interval_months' => 6])->assertSessionHasNoErrors();
        $m = AssetMaintenance::first();
        $this->post("/assets/maintenance/{$m->id}/complete", ['done_on' => '2026-12-15', 'cost' => 40])->assertSessionHasNoErrors();
        $this->assertSame('done', $m->fresh()->status);
        $this->assertSame('available', $this->camera->fresh()->status);
        $next = AssetMaintenance::where('status', 'scheduled')->first();
        $this->assertSame('2027-06-15', $next->scheduled_on->toDateString());
        $this->post("/assets/maintenance/{$m->id}/complete", ['done_on' => '2026-12-15'])->assertSessionHasErrors('done_on');

        $viewer = $this->userWith(['assets.view' => 'all']);
        $this->actingAs($viewer)->get('/assets/maintenance')->assertInertia(fn (Assert $p) => $p->component('assets/Maintenance')->where('can.manage', false)->has('rows', 1));
        $this->actingAs($viewer)->post('/assets/maintenance', ['asset_id' => $this->camera->id, 'type' => 'repair', 'title' => 'x', 'scheduled_on' => '2026-12-20'])->assertForbidden();
    }

    public function test_subscriptions_costs_and_renewal(): void
    {
        ExchangeRate::create(['currency_code' => 'TRY', 'date' => '2026-12-15', 'rate' => 40]);
        $this->actingAs($this->team)->post('/assets/subscriptions', ['name' => 'Adobe CC', 'category' => 'software', 'cost' => 600, 'currency' => 'USD', 'cycle' => 'yearly', 'renews_on' => '2026-12-20', 'status' => 'active', 'seats' => 3])->assertSessionHasNoErrors();
        $this->post('/assets/subscriptions', ['name' => 'استضافة', 'category' => 'hosting', 'cost' => 2000, 'currency' => 'TRY', 'cycle' => 'monthly', 'renews_on' => '2027-01-31', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->get('/assets/subscriptions')->assertInertia(fn (Assert $p) => $p->where('costs.monthly_usd', 100)->where('costs.yearly_usd', 1200)->where('rows.0.days', 5));

        $hosting = Subscription::where('category', 'hosting')->first();
        $this->post("/assets/subscriptions/{$hosting->id}/renew")->assertRedirect();
        $this->assertSame('2027-02-28', $hosting->fresh()->renews_on->toDateString());
    }

    public function test_daily_reminders_are_sent_once(): void
    {
        $owner = User::factory()->create();
        Subscription::create(['name' => 'Adobe CC', 'cost' => 600, 'currency' => 'USD', 'cycle' => 'yearly', 'renews_on' => '2026-12-20', 'owner_id' => $owner->id]);
        Subscription::create(['name' => 'Domain', 'cost' => 15, 'currency' => 'USD', 'cycle' => 'yearly', 'renews_on' => '2027-03-01']);
        AssetMaintenance::create(['asset_id' => $this->lens->id, 'title' => 'معايرة', 'scheduled_on' => '2026-12-17', 'status' => 'scheduled']);
        $this->camera->update(['warranty_expires_at' => '2027-01-05']);

        $this->artisan('assets:reminders')->assertSuccessful();
        $kinds = $this->team->notifications()->get()->pluck('data.kind')->sort()->values()->all();
        $this->assertSame(['assets.maintenance', 'assets.renewal', 'assets.warranty'], $kinds);
        $this->assertSame('assets.renewal', $owner->notifications()->first()->data['kind']);

        $this->artisan('assets:reminders');
        $this->assertSame(3, $this->team->notifications()->count());

        // After renewal the next date is reminded again when it comes close.
        Subscription::where('name', 'Adobe CC')->first()->update(['renews_on' => '2026-12-18']);
        $this->artisan('assets:reminders');
        $this->assertSame(4, $this->team->notifications()->count());
    }
}
