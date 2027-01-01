<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the tenant from the path: /s/{school}/...
 *
 * - 404 for unknown slugs (don't reveal which schools exist).
 * - 403 when the logged-in user belongs to another school.
 * - 423 when the school is suspended/archived.
 * - Sets URL defaults so route('fees.index') needs no school argument.
 * - Removes {school} from the route parameters so controllers never receive it.
 */
class ResolveTenant
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $param = $request->route('school');

        $school = $param instanceof School
            ? $param
            : School::query()->where('slug', (string) $param)->first();

        abort_if($school === null, 404);

        $user = $request->user();

        if ($user !== null && ! $user->belongsToSchool($school)) {
            abort(403, 'You do not have access to this school.');
        }

        if (! $school->isAccessible() && ! $user?->isSuperAdmin()) {
            abort(423, 'This school account is currently suspended.');
        }

        $this->tenant->set($school);
        URL::defaults(['school' => $school->slug]);
        $request->route()->forgetParameter('school');

        return $next($request);
    }
}
