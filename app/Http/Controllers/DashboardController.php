<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\Widgets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dashboard: cards chosen by permission and arranged by each person. The page arrives at once with
 * the layout; every visible card's data follows as a deferred prop (one request per card, in parallel).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $layout = Widgets::layout($user);
        $props = ['layout' => $layout];
        foreach ($layout as $card) {
            if (! $card['hidden']) {
                $props['w_'.$card['key']] = Inertia::defer(fn () => Widgets::data($user, $card['key']), $card['key'], rescue: true);
            }
        }

        return Inertia::render('Dashboard', $props);
    }

    public function layout(Request $request): RedirectResponse
    {
        $keys = array_keys(Widgets::CARDS);
        $data = $request->validate([
            'order' => ['present', 'array'], 'order.*' => [Rule::in($keys)],
            'hidden' => ['present', 'array'], 'hidden.*' => [Rule::in($keys)],
            'reset' => ['nullable', 'boolean'],
        ]);
        if ($request->boolean('reset')) {
            $request->user()->forceFill(['dashboard_layout' => null])->save();
        } else {
            Widgets::save($request->user(), $data);
        }

        return back();
    }
}
