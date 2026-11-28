<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Models\TimeEntry;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HrReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CurrencySeeder::class, NumberSequenceSeeder::class]);
        $this->travelTo(Carbon::parse('2026-12-20 10:00'));
    }

    private function hr(): User
    {
        return $this->userWith(['hr.view' => 'all', 'hr.edit' => 'all']);
    }

    public function test_opening_a_cycle_creates_reviews_with_the_manager_as_reviewer(): void
    {
        $hr = $this->hr();
        $manager = User::factory()->create();
        $designer = User::factory()->create();
        $freelancer = User::factory()->create();
        Employee::for($designer)->update(['manager_id' => $manager->id]);
        Employee::for($freelancer)->update(['employment_type' => 'freelancer']);

        $this->actingAs($hr)->post('/hr/review-cycles', ['name' => 'تقييم 2026', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31'])->assertSessionHasNoErrors();
        $cycle = ReviewCycle::first();
        $this->assertFalse(PerformanceReview::where('user_id', $freelancer->id)->exists());
        $r = PerformanceReview::where('user_id', $designer->id)->first();
        $this->assertSame($manager->id, $r->reviewer_id);
        $this->assertSame($cycle->id, $r->review_cycle_id);
        $this->assertSame('hr.review', $designer->notifications()->first()->data['kind']);
        $this->assertSame('hr.review', $manager->notifications()->first()->data['kind']);
        // Nobody without a manager reviews themself.
        $this->assertNull(PerformanceReview::where('user_id', $hr->id)->value('reviewer_id'));

        $this->actingAs($this->userWith(['hr.view' => 'all']))->post('/hr/review-cycles', ['name' => 'x', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31'])->assertForbidden();
    }

    public function test_full_review_flow_with_hidden_feedback_until_shared(): void
    {
        $manager = User::factory()->create();
        $u = User::factory()->create();
        Employee::for($u)->update(['manager_id' => $manager->id]);
        $this->actingAs($manager)->post('/hr/reviews', ['user_id' => $u->id, 'title' => 'نهاية فترة التجربة', 'period_start' => '2026-10-01', 'period_end' => '2026-12-31'])->assertRedirect();
        $r = PerformanceReview::first();
        $this->assertSame($manager->id, $r->reviewer_id);

        $this->post("/hr/reviews/{$r->id}/goals", ['title' => 'تسليم في الموعد', 'target' => '90%', 'weight' => 3])->assertRedirect();
        $this->post("/hr/reviews/{$r->id}/goals", ['title' => 'جودة التصاميم', 'weight' => 1]);
        [$g1, $g2] = $r->goals()->get()->all();
        $this->put("/hr/review-goals/{$g1->id}", ['title' => $g1->title, 'weight' => 3, 'manager_score' => 4])->assertRedirect();
        $this->put("/hr/review-goals/{$g2->id}", ['title' => $g2->title, 'weight' => 1, 'manager_score' => 2]);
        $this->put("/hr/reviews/{$r->id}", ['strengths' => 'سريع', 'summary' => 'جيد'])->assertSessionHasNoErrors();
        $this->assertSame(3.5, $r->fresh()->load('goals')->goalScore());

        // The person sees goals but not the reviewer's scores or feedback while it is a draft.
        $this->actingAs($u)->get("/hr/reviews/{$r->id}")->assertInertia(fn (Assert $p) => $p->component('hr/ReviewShow')
            ->missing('review.strengths')->missing('review.goals.0.manager_score')->where('review.goal_score', null)->where('can.self', true)->where('can.manage', false));
        $this->actingAs($u)->put("/hr/reviews/{$r->id}", ['summary' => 'x'])->assertForbidden();
        $this->post("/hr/reviews/{$r->id}/self", ['self_assessment' => 'أنجزت هوية ULFED', 'scores' => [$g1->id => 5, $g2->id => 4], 'submit' => true])->assertSessionHasNoErrors();
        $this->assertNotNull($r->fresh()->self_submitted_at);
        $this->assertSame(5, $g1->fresh()->self_score);

        $this->actingAs($manager)->post("/hr/reviews/{$r->id}/share")->assertSessionHasErrors('overall_rating');
        $this->put("/hr/reviews/{$r->id}", ['overall_rating' => 4]);
        $this->post("/hr/reviews/{$r->id}/share")->assertSessionHasNoErrors();
        $this->actingAs($u)->post("/hr/reviews/{$r->id}/self", ['self_assessment' => 'تعديل'])->assertSessionHasErrors('self_assessment');
        $this->get("/hr/reviews/{$r->id}")->assertInertia(fn (Assert $p) => $p->where('review.strengths', 'سريع')->where('review.goals.0.manager_score', 4)->where('can.acknowledge', true));
        $this->post("/hr/reviews/{$r->id}/acknowledge", ['comment' => 'شكراً'])->assertSessionHasNoErrors();
        $this->assertSame('acknowledged', $r->fresh()->status);
        $this->actingAs($manager)->put("/hr/reviews/{$r->id}", ['summary' => 'تغيير'])->assertForbidden();
    }

    public function test_access_scopes_and_closed_cycles(): void
    {
        $hr = $this->hr();
        $u = User::factory()->create();
        $stranger = User::factory()->create();
        $this->actingAs($hr)->post('/hr/review-cycles', ['name' => 'Q4', 'period_start' => '2026-10-01', 'period_end' => '2026-12-31'])->assertSessionHasNoErrors();
        $r = PerformanceReview::where('user_id', $u->id)->first();
        $this->assertSame($hr->id, $r->reviewer_id);

        $this->actingAs($stranger)->get("/hr/reviews/{$r->id}")->assertForbidden();
        $this->actingAs($stranger)->post('/hr/reviews', ['user_id' => $u->id, 'title' => 'x', 'period_start' => '2026-01-01', 'period_end' => '2026-02-01'])->assertForbidden();
        $this->actingAs($hr)->put("/hr/reviews/{$r->id}", ['reviewer_id' => $u->id])->assertSessionHasErrors('reviewer_id');

        $this->actingAs($hr)->post('/hr/review-cycles/'.ReviewCycle::first()->id.'/toggle')->assertRedirect();
        $this->put("/hr/reviews/{$r->id}", ['summary' => 'x'])->assertForbidden();
        $this->actingAs($u)->get('/hr/reviews')->assertInertia(fn (Assert $p) => $p->component('hr/Reviews')->where('mine.0.id', $r->id)->where('team', [])->where('can.cycles', false));
    }

    public function test_metrics_and_goal_carry_over(): void
    {
        $hr = $this->hr();
        $u = User::factory()->create();
        TimeEntry::create(['user_id' => $u->id, 'started_at' => '2026-11-03 09:00', 'ended_at' => '2026-11-03 12:00', 'minutes' => 180, 'billable' => true, 'source' => 'manual']);
        TimeEntry::create(['user_id' => $u->id, 'started_at' => '2026-11-04 09:00', 'ended_at' => '2026-11-04 10:00', 'minutes' => 60, 'billable' => false, 'source' => 'manual']);
        $this->actingAs($hr)->post('/hr/reviews', ['user_id' => $u->id, 'title' => 'Q4', 'period_start' => '2026-10-01', 'period_end' => '2026-12-31']);
        $first = PerformanceReview::first();
        $this->post("/hr/reviews/{$first->id}/goals", ['title' => 'رضا العملاء', 'target' => '4.5/5', 'weight' => 2]);
        $this->get("/hr/reviews/{$first->id}")->assertInertia(fn (Assert $p) => $p->where('metrics.hours', 4)->where('metrics.billable_pct', 75));

        $this->post('/hr/reviews', ['user_id' => $u->id, 'title' => 'Q1 2027', 'period_start' => '2027-01-01', 'period_end' => '2027-03-31']);
        $next = PerformanceReview::latest('id')->first();
        $this->assertSame(['رضا العملاء'], $next->goals()->pluck('title')->all());
        $this->assertNull($next->goals()->first()->manager_score);
    }
}
