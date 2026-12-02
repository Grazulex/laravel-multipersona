<?php

declare(strict_types=1);

namespace Tests\Unit;

use Grazulex\LaravelMultiPersona\Contracts\PersonaInterface;
use Grazulex\LaravelMultiPersona\Models\Persona;
use Grazulex\LaravelMultiPersona\Services\PersonaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Override;
use Tests\Fixtures\Document;
use Tests\Fixtures\PersonaUser;
use Tests\TestCase;

class SessionPointerBindingTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('persona_id')->nullable();
        });
    }

    public function test_the_persona_of_the_previous_user_is_not_used_after_a_user_change(): void
    {
        $first = $this->user(1);
        $second = $this->user(2);
        $firstPersona = $this->persona(1, 'Company A');
        DB::table('documents')->insert(['title' => 'Company A contract', 'persona_id' => $firstPersona->id]);

        $this->actingAs($first);
        $first->switchToPersona($firstPersona);

        Auth::logout();
        $this->actingAs($second);
        $this->nextRequest();

        $this->assertNull(persona());
        $this->assertNull(Document::query()->create(['title' => 'Written by user 2'])->persona_id);
        $this->assertFalse(Session::has('active_persona_id'));
        // The previous user's persona is left untouched
        $this->assertTrue((bool) $firstPersona->fresh()?->is_active);
    }

    public function test_the_active_persona_of_the_new_user_is_used_after_a_user_change(): void
    {
        $first = $this->user(1);
        $second = $this->user(2);
        $firstPersona = $this->persona(1, 'Company A');
        $secondPersona = $this->persona(2, 'Company B', true);

        $this->actingAs($first);
        $first->switchToPersona($firstPersona);

        Auth::logout();
        $this->actingAs($second);
        $this->nextRequest();

        $this->assertSame($secondPersona->id, persona()?->getId());
        $this->assertSame($secondPersona->id, Session::get('active_persona_id'));
        $this->assertSame(2, Session::get('active_persona_user_id'));
    }

    public function test_a_stale_pointer_is_not_resynchronised_with_the_previous_users_persona(): void
    {
        $first = $this->user(1);
        $second = $this->user(2);
        $old = $this->persona(1, 'Old');
        $current = $this->persona(1, 'Current');

        $this->actingAs($first);
        $first->switchToPersona($old);
        $current->activate();

        Auth::logout();
        $this->actingAs($second);
        $this->nextRequest();

        $this->assertNull(persona());
    }

    public function test_the_persona_is_dropped_after_a_logout_without_session_invalidation(): void
    {
        $user = $this->user(1);
        $persona = $this->persona(1, 'Company A');
        $this->actingAs($user);
        $user->switchToPersona($persona);

        Auth::logout();
        $this->nextRequest();

        $this->assertNull(persona());
        $this->assertFalse(Session::has('active_persona_id'));
        $this->assertFalse(Session::has('active_persona_user_id'));
    }

    public function test_the_same_user_keeps_the_persona_across_requests(): void
    {
        $user = $this->user(1);
        $persona = $this->persona(1, 'Company A');
        $this->actingAs($user);
        $user->switchToPersona($persona);

        $this->nextRequest();

        $this->assertSame($persona->id, persona()?->getId());
        $this->assertSame(1, Session::get('active_persona_user_id'));
    }

    public function test_a_resolved_persona_is_not_reused_after_a_user_change_in_the_same_process(): void
    {
        $first = $this->user(1);
        $second = $this->user(2);
        $firstPersona = $this->persona(1, 'Company A');
        $secondPersona = $this->persona(2, 'Company B', true);
        $manager = app(PersonaManager::class);

        $this->actingAs($first);
        $manager->setActive($firstPersona);
        $this->assertSame($firstPersona->id, $manager->id());

        Auth::logout();
        $this->assertNull($manager->current());

        $this->actingAs($second);
        $this->assertSame($secondPersona->id, $manager->id());
    }

    public function test_a_pointer_without_user_binding_applies_to_the_owner_only(): void
    {
        $owner = $this->user(1);
        $other = $this->user(2);
        $persona = $this->persona(1, 'Company A', true);

        // Pointer written by a previous version of the package
        Session::put('active_persona_id', $persona->id);

        $this->actingAs($other);
        $this->assertNotInstanceOf(PersonaInterface::class, persona());

        Session::put('active_persona_id', $persona->id);
        $this->nextRequest();
        $this->actingAs($owner);
        $this->assertSame($persona->id, persona()?->getId());
    }

    public function test_a_pointer_written_for_a_guest_still_applies_to_guests(): void
    {
        $persona = $this->persona(1, 'Kiosk');

        app(PersonaManager::class)->setActive($persona);
        $this->nextRequest();

        $this->assertSame($persona->id, persona()?->getId());
        $this->assertFalse(Session::has('active_persona_user_id'));
    }

    public function test_a_persona_activated_on_behalf_of_another_user_stays_active_for_the_same_user(): void
    {
        $admin = $this->user(1);
        $this->user(2);
        $customerPersona = $this->persona(2, 'Customer');
        $this->actingAs($admin);

        // setActive() has no ownership check: a privileged "view as" keeps working
        app(PersonaManager::class)->setActive($customerPersona);
        $this->nextRequest();

        $this->assertSame($customerPersona->id, persona()?->getId());
    }

    public function test_clear_forgets_the_user_binding(): void
    {
        $user = $this->user(1);
        $persona = $this->persona(1, 'Company A');
        $this->actingAs($user);
        $user->switchToPersona($persona);

        app(PersonaManager::class)->clear();

        $this->assertFalse(Session::has('active_persona_id'));
        $this->assertFalse(Session::has('active_persona_user_id'));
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
