<?php

namespace App\Http\Controllers\LMS;

use App\Http\Controllers\Controller;
use App\Models\Repartidor;
use App\Models\User;
use App\Support\CommercialGuides;
use App\Support\PlatformGuides;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CommercialGuideController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, ?string $guide = null): Response
    {
        $commercial = CommercialGuides::all();
        $groups = [
            'Base Comercial' => array_slice($commercial, 0, 4, preserve_keys: true),
            'CRM & Ventas' => array_slice($commercial, 4, preserve_keys: true),
            ...PlatformGuides::groups(),
        ];
        $groups['Marketing'] = ['campanas' => $commercial['campanas'], ...$groups['Marketing']];
        $guides = array_replace(...array_values($groups));
        abort_if($guide !== null && ! isset($guides[$guide]), 404);

        $selected = $guide === null ? null : $guides[$guide];
        $slugs = array_keys($guides);
        $position = $guide === null ? null : array_search($guide, $slugs, true);
        $previous = $position === null ? null : ($slugs[$position - 1] ?? null);
        $next = $position === null ? null : ($slugs[$position + 1] ?? null);

        return Inertia::render('LMS/Courses/CommercialGuides', [
            'groups' => collect($groups)->map(fn (array $entries, string $title): array => [
                'title' => $title,
                'guides' => array_map(fn (string $slug): array => [
                    'slug' => $slug,
                    'title' => $guides[$slug]['title'],
                    'summary' => $guides[$slug]['summary'],
                ], array_keys($entries)),
            ])->values()->all(),
            'guide' => $selected === null ? null : [
                'title' => $selected['title'],
                'summary' => $selected['summary'],
                'screen' => $selected['screen'],
                'example' => $selected['example'],
                'steps' => $selected['steps'],
                'practice' => $selected['practice'],
                'moduleUrl' => $this->canOpenModule($request->user(), $selected) ? route($selected['route'], absolute: false) : null,
            ],
            'previous' => $previous === null ? null : ['slug' => $previous, 'title' => $guides[$previous]['title']],
            'next' => $next === null ? null : ['slug' => $next, 'title' => $guides[$next]['title']],
        ]);
    }

    /** @param array{route: string, permission: ?string, role?: ?string} $guide */
    private function canOpenModule(User $user, array $guide): bool
    {
        if ($guide['permission'] !== null && ! $user->canAny(explode('|', $guide['permission']))) {
            return false;
        }

        if (isset($guide['role']) && ! $user->hasRole($guide['role'])) {
            return false;
        }

        if ($guide['route'] === 'repartidor.mapa') {
            if (! $user->is_active || ! $user->hasRole(Repartidor::defaultRole())) {
                return false;
            }

            $profile = $user->repartidor()->first();

            return $profile !== null && (! $profile->isFreelancer() || $profile->isApproved());
        }

        return true;
    }
}
