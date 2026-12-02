<?php

declare(strict_types=1);

namespace Grazulex\LaravelMultiPersona\Middleware;

use Closure;
use Exception;
use Grazulex\LaravelMultiPersona\Contracts\PersonaInterface;
use Grazulex\LaravelMultiPersona\Models\Persona;
use Grazulex\LaravelMultiPersona\Services\PersonaManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetPersonaFromRequest
{
    public function __construct(
        private PersonaManager $personaManager,
        private readonly string $parameterName = 'persona_id'
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, ?string $parameter = null): Response
    {
        $paramName = $parameter ?? $this->parameterName;

        // Try to get persona ID from request parameter or header
        $personaId = $request->get($paramName)
                  ?? $request->header('X-Persona-ID');

        $user = $request->user();

        // Only activate a persona that belongs to the authenticated user.
        if ($personaId && $user !== null && $this->isValidPersonaId($personaId)) {
            try {
                $persona = Persona::query()->find($personaId);

                if ($persona instanceof Persona
                    && $this->personaManager->canActivate($persona, $user)
                    && ! $this->isCurrent($persona)) {
                    $this->personaManager->setActive($persona);
                }
            } catch (Exception $e) {
                // Silently ignore invalid persona IDs
            }
        }

        return $next($request);
    }

    /**
     * Check if the persona is already the active one. It is not activated
     * again: a new activation would remove the time limit of a persona
     * activated temporarily.
     */
    private function isCurrent(Persona $persona): bool
    {
        $current = $this->personaManager->current();

        return $current instanceof PersonaInterface && (string) $current->getId() === (string) $persona->getId();
    }

    /**
     * Check if the persona ID is valid
     */
    private function isValidPersonaId(mixed $personaId): bool
    {
        return is_numeric($personaId) || (is_string($personaId) && ctype_digit($personaId));
    }
}
