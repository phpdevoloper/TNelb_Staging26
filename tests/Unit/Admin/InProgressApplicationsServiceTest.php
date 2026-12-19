<?php

namespace Tests\Unit\Admin;

use App\Services\Admin\InProgressApplicationsService;
use App\Services\Competency\CompetencyAdminQueryService;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Pure-logic tests for the In Progress applications service. No database is touched:
 * allInProgress(), assignedFormCodes() and assignedLicenceIds() are stubbed on a partial mock.
 */
class InProgressApplicationsServiceTest extends TestCase
{
    private function staff(?string $name, ?string $roleCode = null, $role = null, int $id = 1): object
    {
        return (object) ['id' => $id, 'name' => $name, 'role_code' => $roleCode, 'role' => $role];
    }

    private function row(string $appId, ?string $formName, string $updatedAt = '2026-01-01 00:00:00'): object
    {
        return (object) [
            'application_id' => $appId,
            'form_name' => $formName,
            'created_at' => '2025-12-01 00:00:00',
            'updated_at' => $updatedAt,
            'processed_by' => null,
            'status' => 'F',
        ];
    }

    /** @return InProgressApplicationsService&MockInterface */
    private function service(array $rows = [], ?array $codes = null)
    {
        $cc = Mockery::mock(CompetencyAdminQueryService::class);
        $mock = Mockery::mock(InProgressApplicationsService::class, [$cc])->makePartial();
        $mock->shouldReceive('allInProgress')->andReturn(collect($rows));
        if ($codes === null) {
            $mock->shouldNotReceive('assignedFormCodes');
        } else {
            $mock->shouldReceive('assignedFormCodes')->andReturn($codes);
        }

        return $mock;
    }

    // ---- seesAll ----

    public function test_sees_all_for_secretary_and_president_names(): void
    {
        $s = $this->service();
        $this->assertTrue($s->seesAll($this->staff('Secretary')));
        $this->assertTrue($s->seesAll($this->staff('President')));
    }

    public function test_sees_all_for_superadmin_role_code(): void
    {
        $this->assertTrue($this->service()->seesAll($this->staff('Someone', 'SUPADMIN')));
    }

    public function test_sees_all_for_superadmin_via_role_relation(): void
    {
        $role = (object) ['role_code' => 'SUPADMIN'];
        $this->assertTrue($this->service()->seesAll($this->staff('Someone', null, $role)));
    }

    public function test_sees_all_false_for_other_roles_and_null_values(): void
    {
        $s = $this->service();
        $this->assertFalse($s->seesAll($this->staff('Supervisor')));
        $this->assertFalse($s->seesAll($this->staff('Assistant Secretary')));
        $this->assertFalse($s->seesAll($this->staff(null)));
        $this->assertFalse($s->seesAll($this->staff('Supervisor', 'SUP', (object) ['role_code' => 'SUP'])));
    }

    public function test_sees_all_is_case_sensitive(): void
    {
        $s = $this->service();
        $this->assertFalse($s->seesAll($this->staff('secretary')));
        $this->assertFalse($s->seesAll($this->staff('PRESIDENT')));
        $this->assertFalse($s->seesAll($this->staff('Secretary ')));
        $this->assertFalse($s->seesAll($this->staff('X', 'supadmin')));
    }

    // ---- forStaff ----

    public function test_for_staff_null_user_returns_empty(): void
    {
        $result = $this->service([$this->row('A1', 'A')])->forStaff(null);

        $this->assertCount(0, $result);
    }

    public function test_for_staff_privileged_gets_all_rows_unfiltered_in_order(): void
    {
        $rows = [$this->row('A1', 'B'), $this->row('A2', 'W'), $this->row('A3', null)];
        $result = $this->service($rows)->forStaff($this->staff('Secretary'));

        $this->assertSame(['A1', 'A2', 'A3'], $result->pluck('application_id')->all());
    }

    public function test_for_staff_superadmin_gets_all_rows(): void
    {
        $rows = [$this->row('A1', 'B'), $this->row('A2', 'S')];
        $result = $this->service($rows)->forStaff($this->staff('Admin', 'SUPADMIN'));

        $this->assertCount(2, $result);
    }

    public function test_for_staff_filters_by_assigned_codes_case_insensitive_and_trimmed(): void
    {
        $rows = [
            $this->row('A1', 'a'),
            $this->row('A2', ' SA '),
            $this->row('A3', 'B'),
            $this->row('A4', 'wh'),
            $this->row('A5', null),
            $this->row('A6', 'A'),
        ];
        $result = $this->service($rows, ['A', 'SA'])->forStaff($this->staff('Supervisor'));

        $this->assertSame(['A1', 'A2', 'A6'], $result->pluck('application_id')->all());
        // values() re-indexes
        $this->assertSame([0, 1, 2], $result->keys()->all());
    }

    public function test_for_staff_no_assigned_codes_returns_empty(): void
    {
        $result = $this->service([$this->row('A1', 'A')], [])->forStaff($this->staff('Supervisor'));

        $this->assertCount(0, $result);
    }

    public function test_for_staff_does_not_load_rows_when_no_codes(): void
    {
        $cc = Mockery::mock(CompetencyAdminQueryService::class);
        $mock = Mockery::mock(InProgressApplicationsService::class, [$cc])->makePartial();
        $mock->shouldReceive('assignedFormCodes')->andReturn([]);
        $mock->shouldNotReceive('allInProgress');

        $this->assertCount(0, $mock->forStaff($this->staff('Staff')));
    }

    public function test_for_staff_preserves_source_ordering(): void
    {
        $rows = [
            $this->row('N3', 'B', '2026-03-01'),
            $this->row('N2', 'A', '2026-02-01'),
            $this->row('N1', 'B', '2026-01-01'),
        ];
        $result = $this->service($rows, ['A', 'B'])->forStaff($this->staff('Supervisor'));

        $this->assertSame(['N3', 'N2', 'N1'], $result->pluck('application_id')->all());
    }

    public function test_for_staff_form_w_assignee_does_not_see_eb_rows(): void
    {
        // Form W assignee: assignedFormCodes() yields ['W'] only (cert code B is not accepted for
        // competency licences), so an EB row with form_name 'B' must be excluded.
        $rows = [$this->row('EB1', 'B'), $this->row('W1', 'W')];
        $result = $this->service($rows, ['W'])->forStaff($this->staff('Supervisor'));

        $this->assertSame(['W1'], $result->pluck('application_id')->all());
    }

    // ---- assignedFormCodes (stubbable part only) ----

    public function test_assigned_form_codes_empty_when_no_licence_ids(): void
    {
        $cc = Mockery::mock(CompetencyAdminQueryService::class);
        $mock = Mockery::mock(InProgressApplicationsService::class, [$cc])->makePartial();
        $mock->shouldReceive('assignedLicenceIds')->andReturn([]);

        $this->assertSame([], $mock->assignedFormCodes($this->staff('Supervisor')));
    }
}
