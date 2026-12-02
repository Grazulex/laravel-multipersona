<?php

declare(strict_types=1);

namespace Tests\Unit\Audit;

use Grazulex\LaravelMultiPersona\Contracts\PersonaInterface;
use Grazulex\LaravelMultiPersona\Events\PersonaSwitched;
use Grazulex\LaravelMultiPersona\Listeners\CachePersonaPermissions;
use Grazulex\LaravelMultiPersona\Models\Persona;
use Grazulex\LaravelMultiPersona\Models\PersonaSwitchLog;
use Grazulex\LaravelMultiPersona\Services\PersonaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Override;
use Tests\Fixtures\PersonaUser;
use Tests\TestCase;

/**
 * A switch made before anything read the active persona in the request
 * (a fresh PersonaManager) is a switch like any other.
 */
class FirstSwitchOfRequestTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function test_the_first_switch_of_a_request_is_recorded(): void
    {
        $user = $this->user(1);
        $customer = $this->persona(1, 'Customer');
        $admin = $this->persona(1, 'Admin');
        $this->actingAs($user);
        $user->switchToPersona($customer);

        $this->nextRequest();
        $user->switchToPersona($admin);

        /** @var PersonaSwitchLog $log */
        $log = PersonaSwitchLog::query()->sole();

        $this->assertSame(1, $log->user_id);
        $this->assertSame($customer->id, $log->from_persona_id);
        $this->assertSame($admin->id, $log->to_persona_id);
    }

    public function test_the_first_switch_of_a_request_dispatches_persona_switched(): void
    {
        $user = $this->user(1);
        $customer = $this->persona(1, 'Customer', true);
        $admin = $this->persona(1, 'Admin');
        $this->actingAs($user);
        Event::fake([PersonaSwitched::class]);

        app(PersonaManager::class)->switchTo($admin);

        Event::assertDispatched(PersonaSwitched::class, fn (PersonaSwitched $event): bool => $event->getPreviousPersona()?->getId() === $customer->id
            && $event->getPersona()->getId() === $admin->id);
    }

    public function test_the_first_temporary_switch_of_a_request_is_recorded(): void
    {
        $user = $this->user(1);
        $customer = $this->persona(1, 'Customer', true);
        $admin = $this->persona(1, 'Admin');
        $this->actingAs($user);

        $user->switchToPersonaFor($admin, 600);

        /** @var PersonaSwitchLog $log */
        $log = PersonaSwitchLog::query()->sole();

        $this->assertSame($customer->id, $log->from_persona_id);
        $this->assertSame($admin->id, $log->to_persona_id);
        $this->assertSame('setActiveFor', $log->context['method'] ?? null);
    }

    public function test_the_cache_of_the_previous_persona_is_forgotten_by_the_first_switch(): void
    {
        $user = $this->user(1);
        $customer = $this->persona(1, 'Customer');
        $admin = $this->persona(1, 'Admin');
        $this->actingAs($user);
        $user->switchToPersona($customer);
        $this->assertNotNull(CachePersonaPermissions::cached($user, $customer));

        $this->nextRequest();
        $user->switchToPersona($admin);

        $this->assertNull(CachePersonaPermissions::cached($user, $customer));
    }

    public function test_an_initial_activation_is_still_not_recorded(): void
    {
        $user = $this->user(1);
        $customer = $this->persona(1, 'Customer');
        $this->actingAs($user);

        $user->switchToPersona($customer);

        $this->assertSame(0, PersonaSwitchLog::query()->count());
    }

    #[Override]
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('multipersona.audit.enabled', true);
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
