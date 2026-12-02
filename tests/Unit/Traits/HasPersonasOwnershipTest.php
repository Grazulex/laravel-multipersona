<?php

declare(strict_types=1);

namespace Tests\Unit\Traits;

use Grazulex\LaravelMultiPersona\Events\PersonaActivated;
use Grazulex\LaravelMultiPersona\Models\Persona;
use Grazulex\LaravelMultiPersona\Services\PersonaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Override;
use Tests\Fixtures\PersonaUser;
use Tests\TestCase;

class HasPersonasOwnershipTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function test_switch_to_persona_refuses_an_instance_of_another_user(): void
    {
        $attacker = $this->user(1);
        $this->user(2);
        $own = $this->persona(1, 'Own', true);
        $victimDefault = $this->persona(2, 'Victim default', true);
        $victimAdmin = $this->persona(2, 'Victim admin');
        $this->actingAs($attacker);
        Event::fake([PersonaActivated::class]);

        $bound = Persona::query()->findOrFail($victimAdmin->id);

        $this->assertFalse($attacker->switchToPersona($bound));

        Event::assertNotDispatched(PersonaActivated::class);
        $this->assertFalse((bool) $victimAdmin->fresh()?->is_active);
        $this->assertTrue((bool) $victimDefault->fresh()?->is_active);
        $this->assertSame($own->id, app(PersonaManager::class)->id());
    }

    public function test_switch_to_persona_for_refuses_an_instance_of_another_user(): void
    {
        $attacker = $this->user(1);
        $this->user(2);
        $victimAdmin = $this->persona(2, 'Victim admin');
        $this->actingAs($attacker);

        $this->assertFalse($attacker->switchToPersonaFor(Persona::query()->findOrFail($victimAdmin->id), 600));

        $this->assertFalse((bool) $victimAdmin->fresh()?->is_active);
        $this->assertNull(app(PersonaManager::class)->current());
    }

    public function test_switch_to_persona_refuses_the_id_of_another_users_persona(): void
    {
        $attacker = $this->user(1);
        $this->user(2);
        $victimAdmin = $this->persona(2, 'Victim admin');
        $this->actingAs($attacker);

        $this->assertFalse($attacker->switchToPersona($victimAdmin->id));
        $this->assertFalse($attacker->switchToPersona((string) $victimAdmin->id));
        $this->assertFalse($attacker->switchToPersonaFor($victimAdmin->id, 600));
        $this->assertFalse((bool) $victimAdmin->fresh()?->is_active);
    }

    public function test_switch_to_persona_accepts_an_own_instance_loaded_outside_the_relation(): void
    {
        $user = $this->user(1);
        $persona = $this->persona(1, 'Own');
        $this->actingAs($user);

        $this->assertTrue($user->switchToPersona(Persona::query()->findOrFail($persona->id)));
        $this->assertSame($persona->id, app(PersonaManager::class)->id());
    }

    public function test_switch_to_persona_for_accepts_an_own_instance(): void
    {
        $user = $this->user(1);
        $persona = $this->persona(1, 'Own');
        $this->actingAs($user);

        $this->assertTrue($user->switchToPersonaFor(Persona::query()->findOrFail($persona->id), 600));
        $this->assertTrue(app(PersonaManager::class)->isTemporary());
    }

    public function test_switch_to_persona_compares_keys_of_different_types(): void
    {
        $user = $this->user(1);
        $persona = $this->persona(1, 'Own');
        $persona->setAttribute('user_id', '1');
        $this->actingAs($user);

        $this->assertTrue($user->switchToPersona($persona));
    }

    public function test_an_unsaved_user_cannot_switch_to_a_persona_without_owner_match(): void
    {
        $persona = $this->persona(1, 'Own');

        $this->assertFalse((new PersonaUser)->switchToPersona($persona));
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
