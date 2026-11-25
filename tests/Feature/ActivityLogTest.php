<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_spv_and_manager_can_access_activity_logs(): void
    {
        $spv = User::factory()->create(['role' => Role::Spv]);
        $manager = User::factory()->create(['role' => Role::Manager]);

        $this->actingAs($spv)
            ->get(route('activity-logs.index'))
            ->assertOk();

        $this->actingAs($manager)
            ->get(route('activity-logs.index'))
            ->assertOk();
    }

    public function test_admin_and_teknisi_cannot_access_activity_logs(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $teknisi = User::factory()->create(['role' => Role::Teknisi]);

        $this->actingAs($admin)
            ->get(route('activity-logs.index'))
            ->assertForbidden();

        $this->actingAs($teknisi)
            ->get(route('activity-logs.index'))
            ->assertForbidden();
    }

    public function test_activity_log_filters_work(): void
    {
        $spv = User::factory()->create(['role' => Role::Spv]);

        ActivityLog::create([
            'user_id' => $spv->id,
            'user_name' => $spv->name,
            'user_role' => $spv->role->value,
            'action' => 'CREATE',
            'module' => 'work_order',
            'subject_ref' => 'WO-TEST-001',
            'description' => 'Test log description',
        ]);

        $response = $this->actingAs($spv)
            ->get(route('activity-logs.index', ['q' => 'WO-TEST-001']))
            ->assertOk();
    }
}
