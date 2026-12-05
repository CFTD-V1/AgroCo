<?php

namespace App\Tenancy;

use App\Models\Membership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fija la empresa activa a partir de las membresías del usuario autenticado.
 * Con varias membresías, la cabecera X-Tenant (uuid de la empresa) elige cuál.
 */
class ResolveTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $memberships = Membership::query()
            ->with('tenant')
            ->where('user_id', $user->getKey())
            ->get();

        $requested = $request->header(config('tenancy.header'));

        $membership = $requested
            ? $memberships->first(fn (Membership $m) => $m->tenant->uuid === $requested)
            : $memberships->sortBy('id')->first();

        if (! $membership) {
            return response()->json([
                'message' => $requested
                    ? 'No perteneces a la empresa indicada.'
                    : 'Tu cuenta no está asociada a ninguna empresa.',
            ], 403);
        }

        if (! $membership->tenant->isActive()) {
            return response()->json([
                'message' => 'La empresa está suspendida. Contacta a su administrador.',
            ], 403);
        }

        $this->context->set($membership->tenant);

        return $next($request);
    }

    /** La conexión puede reutilizarse: no dejar la empresa fijada para la siguiente petición. */
    public function terminate(Request $request, Response $response): void
    {
        $this->context->clear();
    }
}
