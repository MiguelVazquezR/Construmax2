<?php

namespace Tests\Feature;

use App\Models\FaceEnrollment;
use App\Models\PayrollProfile;
use App\Models\PayrollSetting;
use App\Models\Technician;
use App\Models\User;
use App\Services\Payroll\FaceRecognition\FaceRecognitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TechnicianControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['is_active' => true]);
    }

    // --- index ---

    public function test_index_renders_technicians_page(): void
    {
        User::factory()->count(2)->asTechnician()->create();

        $this->actingAs($this->user)
            ->get(route('technicians.index'))
            ->assertInertia(fn ($page) => $page
                ->component('Technicians/Index')
                ->has('technicians.data', 2)
            );
    }

    // --- create ---

    public function test_create_renders_form(): void
    {
        $this->actingAs($this->user)
            ->get(route('technicians.create'))
            ->assertInertia(fn ($page) => $page
                ->component('Technicians/Create')
                ->has('availableSpecialties')
                ->has('roles')
            );
    }

    // --- store ---

    public function test_store_creates_technician_with_user(): void
    {
        $data = [
            'name' => 'John Technician',
            'email' => 'john.tech@test.com',
            'phone' => '8112345678',
            'is_internal' => false,
            'state' => 'Nuevo León',
            'city' => 'Monterrey',
            'specialties' => ['Electricidad baja tensión', 'Plomería / Fontanería'],
        ];

        $this->actingAs($this->user)
            ->post(route('technicians.store'), $data)
            ->assertRedirect(route('technicians.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['email' => 'john.tech@test.com']);
        $this->assertDatabaseHas('technicians', ['phone' => '8112345678']);
    }

    public function test_store_marks_the_technician_user_as_cmi_collaborator(): void
    {
        $this->actingAs($this->user)
            ->post(route('technicians.store'), [
                'name' => 'CMI Technician',
                'email' => 'cmi.tech@test.com',
                'phone' => '8112345678',
                'is_internal' => false,
                'is_cmi' => true,
                'state' => 'Nuevo León',
                'city' => 'Monterrey',
                'specialties' => ['Electricidad baja tensión'],
            ])
            ->assertRedirect(route('technicians.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'cmi.tech@test.com',
            'is_cmi' => true,
        ]);
    }

    public function test_store_creates_an_active_internal_technician_with_assigned_roles(): void
    {
        $role = Role::create(['name' => 'technician', 'guard_name' => 'web']);

        $this->actingAs($this->user)
            ->post(route('technicians.store'), [
                'name' => 'Internal Technician',
                'email' => 'internal.tech@test.com',
                'phone' => '8112345678',
                'password' => 'SecurePass123!',
                'is_internal' => true,
                'roles' => [$role->name],
            ])
            ->assertRedirect(route('technicians.index'));

        $internalUser = User::where('email', 'internal.tech@test.com')->firstOrFail();

        $this->assertTrue($internalUser->is_active);
        $this->assertTrue($internalUser->hasRole($role));
        $this->assertTrue((bool) $internalUser->technician->is_internal);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('SecurePass123!', $internalUser->password));
    }

    public function test_store_requires_email_and_role_for_internal_technicians(): void
    {
        $this->actingAs($this->user)
            ->post(route('technicians.store'), [
                'name' => 'Internal Technician',
                'phone' => '8112345678',
                'is_internal' => true,
            ])
            ->assertSessionHasErrors(['email', 'password', 'roles']);
    }

    public function test_external_technicians_cannot_log_in_even_if_active(): void
    {
        $externalUser = User::factory()->externalTechnician()->create([
            'email' => 'external.tech@test.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->post(route('login'), [
            'email' => $externalUser->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
    }

    public function test_active_internal_technicians_can_log_in(): void
    {
        $internalUser = User::factory()->internalTechnician()->create([
            'email' => 'internal.tech@test.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->post(route('login'), [
            'email' => $internalUser->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($internalUser);
    }

    public function test_store_requires_name_and_phone(): void
    {
        $this->actingAs($this->user)
            ->post(route('technicians.store'), [])
            ->assertSessionHasErrors(['name', 'phone']);
    }

    // --- show ---

    public function test_show_displays_technician(): void
    {
        $techUser = User::factory()->externalTechnician()->create();

        $this->actingAs($this->user)
            ->get(route('technicians.show', $techUser->technician))
            ->assertInertia(fn ($page) => $page
                ->component('Technicians/Show')
                ->has('technician')
                ->has('kpis')
            );
    }

    // --- edit ---

    public function test_edit_renders_form(): void
    {
        $techUser = User::factory()->asTechnician()->create();

        $this->actingAs($this->user)
            ->get(route('technicians.edit', $techUser->technician))
            ->assertInertia(fn ($page) => $page
                ->component('Technicians/Edit')
                ->has('technician')
                ->has('roles')
            );
    }

    // --- update ---

    public function test_update_modifies_technician(): void
    {
        $techUser = User::factory()->externalTechnician()->create();
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->put(route('technicians.update', $technician), [
                'name' => 'Updated Tech',
                'phone' => '8198765432',
                'status' => 'Activo',
            ])
            ->assertRedirect(route('technicians.show', $technician->id))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $techUser->id,
            'name' => 'Updated Tech',
        ]);
        $this->assertDatabaseHas('technicians', [
            'id' => $technician->id,
            'phone' => '8198765432',
        ]);
    }

    public function test_update_changes_the_cmi_flag_of_the_technician(): void
    {
        $techUser = User::factory()->externalTechnician()->create(['is_cmi' => true]);
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->put(route('technicians.update', $technician), [
                'name' => $techUser->name,
                'phone' => $technician->phone,
                'status' => 'Activo',
                'is_cmi' => false,
            ])
            ->assertRedirect(route('technicians.show', $technician->id));

        $this->assertDatabaseHas('users', [
            'id' => $techUser->id,
            'is_cmi' => false,
        ]);
    }

    public function test_update_assigns_roles_and_activates_a_technician_changed_to_internal(): void
    {
        $role = Role::create(['name' => 'technician', 'guard_name' => 'web']);
        $techUser = User::factory()->externalTechnician()->create(['is_active' => false]);
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->put(route('technicians.update', $technician), [
                'name' => $techUser->name,
                'email' => $techUser->email,
                'phone' => $technician->phone,
                'status' => 'Activo',
                'is_internal' => true,
                'password' => 'SecurePass123!',
                'roles' => [$role->name],
            ])
            ->assertRedirect(route('technicians.show', $technician->id));

        $this->assertTrue($techUser->fresh()->is_active);
        $this->assertTrue($techUser->fresh()->hasRole($role));
        $this->assertTrue((bool) $technician->fresh()->is_internal);
    }

    public function test_update_activates_a_previously_disabled_internal_technician_who_is_not_dismissed(): void
    {
        $role = Role::create(['name' => 'technician', 'guard_name' => 'web']);
        $techUser = User::factory()->internalTechnician()->create(['is_active' => false]);
        $technician = $techUser->technician;
        $technician->update(['status' => 'Activo']);

        $this->actingAs($this->user)
            ->put(route('technicians.update', $technician), [
                'name' => $techUser->name,
                'email' => $techUser->email,
                'phone' => $technician->phone,
                'status' => 'Activo',
                'is_internal' => true,
                'password' => 'SecurePass123!',
                'roles' => [$role->name],
            ])
            ->assertRedirect(route('technicians.show', $technician->id));

        $this->assertTrue($techUser->fresh()->is_active);
    }

    public function test_changing_a_technician_to_external_removes_roles_and_login_access(): void
    {
        $role = Role::create(['name' => 'technician', 'guard_name' => 'web']);
        $techUser = User::factory()->internalTechnician()->create();
        $techUser->assignRole($role);
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->put(route('technicians.update', $technician), [
                'name' => $techUser->name,
                'email' => $techUser->email,
                'phone' => $technician->phone,
                'status' => 'Activo',
                'is_internal' => false,
            ])
            ->assertRedirect(route('technicians.show', $technician->id));

        $this->assertFalse($techUser->fresh()->is_active);
        $this->assertFalse($techUser->fresh()->hasRole($role));
        $this->assertFalse((bool) $technician->fresh()->is_internal);
    }

    // --- updateStatus ---

    public function test_update_status_changes_technician_status(): void
    {
        $techUser = User::factory()->asTechnician(['status' => 'Activo'])->create();
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->put(route('technicians.update-status', $technician), ['status' => 'Inactivo'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('technicians', [
            'id' => $technician->id,
            'status' => 'Inactivo',
        ]);
    }

    public function test_update_status_requires_valid_status(): void
    {
        $techUser = User::factory()->asTechnician()->create();
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->put(route('technicians.update-status', $technician), ['status' => 'Invalid'])
            ->assertSessionHasErrors('status');
    }

    // --- updateRating ---

    public function test_update_rating_sets_rating_avg(): void
    {
        $techUser = User::factory()->asTechnician(['rating_avg' => 3.0])->create();
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->put(route('technicians.update-rating', $technician), ['rating' => 4.5])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('technicians', [
            'id' => $technician->id,
            'rating_avg' => 4.5,
        ]);
    }

    // --- quickStore ---

    public function test_quick_store_creates_technician_and_returns_json(): void
    {
        $data = [
            'name' => 'Quick Tech',
            'phone' => '8111111111',
            'is_internal' => true,
        ];

        $this->actingAs($this->user)
            ->post(route('technicians.quick-store'), $data)
            ->assertStatus(201)
            ->assertJsonStructure(['user', 'message']);

        $this->assertDatabaseHas('users', ['name' => 'Quick Tech']);
        $this->assertDatabaseHas('technicians', ['phone' => '8111111111']);
    }

    public function test_quick_store_requires_name_and_phone(): void
    {
        $this->actingAs($this->user)
            ->post(route('technicians.quick-store'), [])
            ->assertSessionHasErrors(['name', 'phone']);
    }

    // --- destroy ---

    public function test_destroy_soft_deletes_an_external_technician(): void
    {
        $techUser = User::factory()->externalTechnician()->create();
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->delete(route('technicians.destroy', $technician))
            ->assertRedirect(route('technicians.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('users', ['id' => $techUser->id]);
        $this->assertDatabaseHas('technicians', ['id' => $technician->id, 'status' => 'Eliminado']);
    }

    public function test_dismissing_an_internal_technician_saves_the_termination_date(): void
    {
        $techUser = User::factory()->internalTechnician()->create();
        $technician = $techUser->technician;
        $profile = PayrollProfile::create([
            'user_id' => $techUser->id,
            'hire_date' => '2026-01-15',
            'is_payroll_subject' => true,
        ]);

        $this->actingAs($this->user)
            ->delete(route('technicians.destroy', $technician), ['termination_date' => '2026-09-20'])
            ->assertRedirect(route('technicians.index'))
            ->assertSessionHas('success');

        // The technician stays in the system (reactivatable) but deactivated.
        $this->assertFalse((bool) $techUser->fresh()->is_active);
        $this->assertFalse($techUser->fresh()->trashed());
        $this->assertSame('Inactivo', $technician->fresh()->status);
        $this->assertSame('2026-09-20', $profile->fresh()->termination_date->toDateString());

        // Still in the payroll period that contains the date, gone afterwards.
        $this->assertTrue(PayrollProfile::payrollSubjectOn('2026-09-16')->whereKey($profile->id)->exists());
        $this->assertFalse(PayrollProfile::payrollSubjectOn('2026-10-01')->whereKey($profile->id)->exists());
    }

    public function test_dismissing_an_internal_technician_rejects_a_date_before_the_hire_date(): void
    {
        $techUser = User::factory()->asTechnician(['is_internal' => true, 'status' => 'Activo'])->create();
        $technician = $techUser->technician;
        $profile = PayrollProfile::create([
            'user_id' => $techUser->id,
            'hire_date' => '2026-01-15',
            'is_payroll_subject' => true,
        ]);

        $this->actingAs($this->user)
            ->delete(route('technicians.destroy', $technician), ['termination_date' => '2025-12-31'])
            ->assertSessionHasErrors('termination_date');

        $this->assertTrue((bool) $techUser->fresh()->is_active);
        $this->assertSame('Activo', $technician->fresh()->status);
        $this->assertNull($profile->fresh()->termination_date);
    }

    public function test_dismissing_an_internal_technician_creates_the_payroll_profile_with_the_date(): void
    {
        $techUser = User::factory()->internalTechnician()->create();
        $technician = $techUser->technician;

        $this->actingAs($this->user)
            ->delete(route('technicians.destroy', $technician), ['termination_date' => '2026-09-20'])
            ->assertRedirect(route('technicians.index'));

        $profile = PayrollProfile::where('user_id', $techUser->id)->first();

        $this->assertNotNull($profile);
        $this->assertSame('2026-09-20', $profile->termination_date->toDateString());
    }

    public function test_reactivating_a_dismissed_internal_technician_clears_the_termination_date(): void
    {
        $techUser = User::factory()->internalTechnician()->create();
        $technician = $techUser->technician;
        $profile = PayrollProfile::create([
            'user_id' => $techUser->id,
            'hire_date' => '2026-01-15',
            'is_payroll_subject' => true,
            'termination_date' => '2026-09-20',
        ]);
        $techUser->update(['is_active' => false]);
        $technician->update(['status' => 'Inactivo']);

        $this->actingAs($this->user)
            ->patch(route('technicians.restore', $technician->id))
            ->assertRedirect(route('technicians.index'))
            ->assertSessionHas('success');

        $this->assertTrue((bool) $techUser->fresh()->is_active);
        $this->assertNull($profile->fresh()->termination_date);
        $this->assertSame('Activo', $technician->fresh()->status);
    }

    public function test_dismissing_an_internal_technician_removes_the_face_reference(): void
    {
        $techUser = User::factory()->internalTechnician()->create();
        $technician = $techUser->technician;

        PayrollProfile::create([
            'user_id' => $techUser->id,
            'is_attendance_subject' => true,
        ]);

        $enrollment = FaceEnrollment::create([
            'user_id' => $techUser->id,
            'collection_id' => 'empleados_construmax',
            'face_id' => 'face-to-remove',
            'external_image_id' => (string) $techUser->id,
            'status' => FaceEnrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);

        $this->mock(FaceRecognitionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('removeFace')->once()->with('face-to-remove');
        });

        $this->actingAs($this->user)
            ->delete(route('technicians.destroy', $technician), ['termination_date' => '2026-09-20'])
            ->assertRedirect(route('technicians.index'));

        $this->assertDatabaseHas('face_enrollments', [
            'id' => $enrollment->id,
            'status' => FaceEnrollment::STATUS_REMOVED,
        ]);
    }

    public function test_reactivating_a_technician_indexes_the_profile_photo_again(): void
    {
        Storage::fake('public');

        PayrollSetting::current()->update(['face_recognition_enabled' => true]);

        $techUser = User::factory()->internalTechnician()->create();
        $technician = $techUser->technician;

        PayrollProfile::create([
            'user_id' => $techUser->id,
            'is_attendance_subject' => true,
            'termination_date' => '2026-09-20',
        ]);

        $techUser->update(['is_active' => false]);
        $technician->update(['status' => 'Inactivo']);
        $techUser->updateProfilePhoto(UploadedFile::fake()->image('rostro.jpg', 300, 300));

        $this->mock(FaceRecognitionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('collectionId')->andReturn('empleados_construmax');
            $mock->shouldReceive('indexFace')->once()->andReturn(['face_id' => 'new-face', 'quality' => 98.0]);
            $mock->shouldNotReceive('removeFace');
        });

        $this->actingAs($this->user)
            ->patch(route('technicians.restore', $technician->id))
            ->assertRedirect(route('technicians.index'));

        $this->assertDatabaseHas('face_enrollments', [
            'user_id' => $techUser->id,
            'face_id' => 'new-face',
            'status' => FaceEnrollment::STATUS_ACTIVE,
        ]);
    }
}
