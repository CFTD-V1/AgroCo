<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Desactiva el aislamiento entre empresas para el resto de la petición.
 * Solo para rutas del operador de plataforma, siempre detrás del middleware 'admin'.
 */
class BypassTenancy
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->bypass();

        return $next($request);
    }
}
