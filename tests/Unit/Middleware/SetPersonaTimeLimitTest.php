<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware;

use Grazulex\LaravelMultiPersona\Contracts\PersonaInterface;
use Grazulex\LaravelMultiPersona\Events\PersonaActivated;
use Grazulex\LaravelMultiPersona\Middleware\SetPersonaFromRequest;
use Grazulex\LaravelMultiPersona\Models\Persona;
use Grazulex\LaravelMultiPersona\Services\PersonaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Override;
use Tests\Fixtures\PersonaUser;
use Tests\TestCase;

class SetPersonaTimeLimitTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function test_requesting_the_current_temporary_persona_keeps_its_time_limit(): void
    {
        $user = $this->user(1);
        $base = $this->persona(1, 'Standard', true);
        $admin = $this->persona(1, 'Admin');
        $this->actingAs($user);
        $user->switchToPersonaFor($admin, 600);

        $this->nextRequest();
        $this->handle($user, (string) $admin->id);

        $this->assertTrue(app(PersonaManager::class)->isTemporary());

        $this->travel(601)->seconds();
        $this->nextRequest();

        $this->assertSame($base->id, persona()?->getId());
        $this->assertFalse((bool) $admin->fresh()?->is_active);
    }

    public function test_requesting_the_current_persona_does_not_activate_it_again(): void
    {
        $user = $this->user(1);
        $persona = $this->persona(1, 'Standard', true);
        $this->actingAs($user);
        Event::fake([PersonaActivated::class]);

        $this->handle($user, (string) $persona->id);

        Event::assertNotDispatched(PersonaActivated::class);
        $this->assertSame($persona->id, persona()?->getId());
    }

    public function test_another_own_persona_is_still_activated(): void
    {
        $user = $this->user(1);
        $this->persona(1, 'Standard', true);
        $admin = $this->persona(1, 'Admin');
        $this->actingAs($user);

        $this->handle($user, (string) $admin->id);

        $this->assertSame($admin->id, persona()?->getId());
        $this->assertFalse(app(PersonaManager::class)->isTemporary());
    }

    public function test_a_persona_of_another_user_is_still_refused(): void
    {
        $user = $this->user(1);
        $this->user(2);
        $foreign = $this->persona(2, 'Foreign');
        $this->actingAs($user);

        $this->handle($user, (string) $foreign->id);

        $this->assertNull(persona());
        $this->assertFalse((bool) $foreign->fresh()?->is_active);
    }

    private function handle(PersonaUser $user, string $personaId): void
    {
        $request = Request::create('/dashboard', 'GET');
        $request->headers->set('X-Persona-ID', $personaId);
        $request->setUserResolver(fn () => $user);

        app(SetPersonaFromRequest::class)->handle($request, fn () => new Response('OK'));
    }

    private function nextRequest(): void
    {
        foreach ([PersonaManager::class, 'multipersona', PersonaInterface::class] as $abstract) {
            $this->app->forgetInstance($abstract);
        }
    }

    private function user(int $id): PersonaUser
    {
        DB::table('users')->insert(['id' => $id]);

        return PersonaUser::query()->findOrFail($id);
    }

    private function persona(int $userId, string $name, bool $active = false): Persona
    {
        return Persona::create([
            'user_id' => $userId,
            'name' => $name,
            'context' => [],
            'is_active' => $active,
        ]);
    }
}
