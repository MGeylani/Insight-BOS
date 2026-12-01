<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\Support\RecordForge;
use Tests\TestCase;

/**
 * Phase 11 permission audit over every route in the app.
 *
 * 1. Every route behind `auth` carries `can:` middleware or matches one of the lists below.
 *    A new route fails here until someone decides which (and, for CHECKED_IN_CODE, writes the check).
 * 2. A signed-in staff member with no permissions at all, and a client portal account, request every
 *    route against real records (forged from the schema). Nothing may succeed (2xx or a «success»
 *    flash) or crash, except the pages everyone has; for the portal account, the portal.
 *
 * Patterns use Str::is on the route URI, optionally prefixed with a method: "GET hr/reviews".
 */
class RouteAccessAuditTest extends TestCase
{
    use RefreshDatabase;

    /** Every signed-in person: their own dashboard, profile, notifications, attendance, leave and work log. */
    private const OPEN_TO_STAFF = [
        '/', 'logout', 'dashboard', 'dashboard/layout', 'profile', 'profile/*', 'help', 'settings',
        'notifications', 'notifications/*', 'inbox', 'privacy', 'privacy/ack', 'attendance/*', 'self/*',
        'hr', 'hr/me', 'verify', 'verify/*', 'GET announcements', 'GET hr/reviews',
    ];

    /** Client portal accounts (the controller allows portal accounts only). */
    private const PORTAL = ['portal', 'portal/*'];

    /** What a portal account may reach besides the portal itself. */
    private const OPEN_TO_PORTAL = [
        'logout', 'dashboard', 'profile', 'profile/*', 'notifications', 'notifications/*', 'inbox', 'verify', 'verify/*', 'attachments',
    ];

    /** No route middleware: the controller or its service checks the permission and scope per record. */
    private const CHECKED_IN_CODE = [
        'announcements', 'announcements/*', 'assets/{asset}', 'attachments', 'attachments/*',
        'finance/advance-requests/*', 'finance/advances', 'finance/advances/*', 'finance/budgets', 'finance/budgets/*',
        'finance/cost-centers', 'finance/cost-centers/*', 'finance/expense-categories', 'finance/expense-categories/*',
        'finance/expenses', 'finance/expenses/*', 'finance/reimbursements', 'finance/reimbursements/*',
        'finance/vendor-payments/*', 'finance/vendors', 'finance/vendors/{vendor}/pay',
        'hr/checklist-items/*', 'hr/employees/{employee}', 'hr/leaves', 'hr/leaves/*', 'hr/payroll/adjustments', 'hr/payroll/adjustments/*',
        'hr/payroll/lines/{line}', 'hr/review-cycles', 'hr/review-cycles/*', 'hr/review-goals/*', 'hr/review-templates', 'hr/review-templates/*',
        'hr/reviews', 'hr/reviews/*',
    ];

    public function test_every_authenticated_route_has_a_permission_check(): void
    {
        $unclassified = [];
        foreach ($this->authRoutes() as $route) {
            if ($this->hasCan($route)) {
                continue;
            }
            foreach ($this->methods($route) as $method) {
                if (! $this->routeMatches($route, $method, [...self::OPEN_TO_STAFF, ...self::PORTAL, ...self::CHECKED_IN_CODE])) {
                    $unclassified[] = "$method {$route->uri()}";
                }
            }
        }

        $this->assertSame([], $unclassified, "Routes without `can:` middleware that no list in this test covers:\n".implode("\n", $unclassified));
    }

    public function test_staff_member_without_permissions_reaches_nothing_else(): void
    {
        $user = User::factory()->create();

        $this->assertNothingSucceeds($user, [...self::OPEN_TO_STAFF]);
    }

    public function test_portal_account_reaches_only_the_portal(): void
    {
        $forge = new RecordForge;
        $client = $forge->make(Client::class);
        $user = User::factory()->create();
        $user->forceFill(['is_guest' => true, 'client_id' => $client->id])->save();

        $this->assertNothingSucceeds($user, [...self::PORTAL, ...self::OPEN_TO_PORTAL], $forge);
    }

    /** @param  list<string>  $open */
    private function assertNothingSucceeds(User $user, array $open, ?RecordForge $forge = null): void
    {
        $forge ??= new RecordForge;
        $this->withoutMiddleware(ThrottleRequests::class);
        $problems = [];
        foreach ($this->authRoutes() as $route) {
            $uri = '/'.ltrim($this->fill($route, $forge), '/');
            foreach ($this->methods($route) as $method) {
                $this->flushSession();
                $res = $this->actingAs($user)->call($method, $uri, [], [], [], ['HTTP_ACCEPT' => 'text/html']);
                $status = $res->getStatusCode();
                if ($status >= 500) {
                    $problems[] = "$method $uri → $status ".Str::limit((string) optional($res->exception)->getMessage(), 200);

                    continue;
                }
                if ($this->routeMatches($route, $method, $open)) {
                    continue;
                }
                if (($status >= 200 && $status < 300) || session()->has('success')) {
                    $problems[] = "$method $uri → $status".(session()->has('success') ? ' «'.session('success').'»' : '');
                }
            }
        }

        $this->assertSame([], $problems, "Reached without permission:\n".implode("\n", $problems));
    }

    /** @return list<Route> */
    private function authRoutes(): array
    {
        return array_values(array_filter(
            Router::getRoutes()->getRoutes(),
            fn (Route $r) => in_array('auth', $r->gatherMiddleware(), true),
        ));
    }

    /** @return list<string> */
    private function methods(Route $route): array
    {
        $methods = array_values(array_diff($route->methods(), ['HEAD']));

        // Route::redirect('/') answers every verb; one is enough.
        return $route->uri() === '/' ? ['GET'] : $methods;
    }

    private function hasCan(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'can:')) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $patterns */
    private function routeMatches(Route $route, string $method, array $patterns): bool
    {
        foreach ($patterns as $p) {
            [$verb, $pattern] = str_contains($p, ' ') ? explode(' ', $p, 2) : [null, $p];
            if ($verb !== null && $verb !== $method) {
                continue;
            }
            if ($pattern === $route->uri() || ($pattern !== '/' && Str::is($pattern, $route->uri()))) {
                return true;
            }
        }

        return false;
    }

    /** The route's URI with a real record behind every model parameter. */
    private function fill(Route $route, RecordForge $forge): string
    {
        $types = [];
        $action = $route->getActionName();
        if (str_contains($action, '@')) {
            [$class, $method] = explode('@', $action);
            foreach ((new ReflectionMethod($class, $method))->getParameters() as $p) {
                $types[$p->getName()] = $p->getType()?->getName();
            }
        }

        return preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($types, $forge, $route) {
            $type = $types[$m[1]] ?? null;
            if ($type && class_exists($type) && is_subclass_of($type, Model::class)) {
                return (string) $forge->make($type)->getRouteKey();
            }

            return match (true) {
                $m[1] === 'month' => now()->subMonth()->format('Y-m'),
                ($route->wheres[$m[1]] ?? null) === '[a-z_.]+' => 'invoice.issued',
                default => '1',
            };
        }, $route->uri());
    }
}
