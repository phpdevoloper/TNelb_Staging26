<?php

namespace Tests\Unit;

use App\Http\Controllers\FormController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use ReflectionClass;
use Tests\TestCase;

/**
 * Form P Power Station rows: "Till date" and the Appointment / Relieving letters.
 * The controller constructor reads the database, so it is built without it.
 */
class FormPWorkExperienceTillDateTest extends TestCase
{
    private const TODAY = '2026-12-14';

    private function controller(): FormController
    {
        $controller = (new ReflectionClass(FormController::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(FormController::class, 'today');
        $prop->setAccessible(true);
        $prop->setValue($controller, self::TODAY);

        return $controller;
    }

    private function invokePrivate(FormController $controller, string $method, array $args)
    {
        $m = new \ReflectionMethod(FormController::class, $method);
        $m->setAccessible(true);

        return $m->invokeArgs($controller, $args);
    }

    /** @return array<string, list<string>> */
    private function workErrors(array $input, bool $requireComplete): array
    {
        $request = Request::create('/form_p/update', 'POST', array_merge(['form_name' => 'P'], $input));
        $validator = Validator::make($request->all(), []);
        $this->invokePrivate($this->controller(), 'validateFormPWorkExperienceDates', [$request, $validator, $requireComplete]);

        return $validator->errors()->toArray();
    }

    private function row(array $overrides = []): array
    {
        return array_merge([
            'work_level' => ['Mettur TPS'],
            'designation' => ['Engineer'],
            'work_date_from' => ['2020-01-01'],
            'work_date_to' => ['2022-01-01'],
            'work_to_till_date' => ['0'],
            'existing_work_document' => ['FORM_P/NEW/EXPERIENCE/a.pdf'],
            'existing_work_relieving_document' => ['FORM_P/NEW/EXPERIENCE/b.pdf'],
            'removed_document_work' => ['0'],
            'removed_document_work_relieving' => ['0'],
        ], $overrides);
    }

    public function test_complete_row_with_both_letters_passes(): void
    {
        $this->assertSame([], $this->workErrors($this->row(), true));
    }

    public function test_till_date_row_needs_no_to_date_and_no_relieving_letter(): void
    {
        $errors = $this->workErrors($this->row([
            'work_date_to' => [''],
            'work_to_till_date' => ['1'],
            'existing_work_relieving_document' => [''],
        ]), true);

        $this->assertSame([], $errors);
    }

    public function test_relieving_letter_is_required_when_not_till_date(): void
    {
        $errors = $this->workErrors($this->row(['existing_work_relieving_document' => ['']]), true);

        $this->assertArrayHasKey('work_relieving_letter.0', $errors);
        $this->assertArrayNotHasKey('work_document.0', $errors);
    }

    public function test_removed_relieving_letter_counts_as_missing(): void
    {
        $errors = $this->workErrors($this->row(['removed_document_work_relieving' => ['1']]), true);

        $this->assertArrayHasKey('work_relieving_letter.0', $errors);
    }

    public function test_appointment_letter_is_always_required(): void
    {
        $errors = $this->workErrors($this->row([
            'work_to_till_date' => ['1'],
            'existing_work_document' => [''],
        ]), true);

        $this->assertArrayHasKey('work_document.0', $errors);
    }

    public function test_drafts_do_not_require_the_letters(): void
    {
        $errors = $this->workErrors($this->row([
            'existing_work_document' => [''],
            'existing_work_relieving_document' => [''],
        ]), false);

        $this->assertArrayNotHasKey('work_document.0', $errors);
        $this->assertArrayNotHasKey('work_relieving_letter.0', $errors);
    }

    public function test_carried_over_renewal_rows_are_exempt(): void
    {
        $errors = $this->workErrors($this->row([
            'appl_type' => 'R',
            'work_id' => ['41'],
            'existing_work_document' => [''],
            'existing_work_relieving_document' => [''],
        ]), true);

        $this->assertArrayNotHasKey('work_document.0', $errors);
        $this->assertArrayNotHasKey('work_relieving_letter.0', $errors);
    }

    public function test_new_renewal_rows_are_not_exempt(): void
    {
        $errors = $this->workErrors($this->row([
            'appl_type' => 'R',
            'work_id' => [''],
            'existing_work_document' => [''],
        ]), true);

        $this->assertArrayHasKey('work_document.0', $errors);
    }

    public function test_till_date_is_stored_as_today_for_form_p(): void
    {
        $request = Request::create('/form_p/store', 'POST', [
            'work_level' => ['Mettur TPS'],
            'designation' => ['Engineer'],
            'work_date_from' => ['2020-01-01'],
            'work_date_to' => [''],
            'work_to_till_date' => ['1'],
        ]);

        $row = $this->invokePrivate($this->controller(), 'mapWorkExperienceRow', [$request, 0, 'P']);

        $this->assertSame(1, $row['work_to_till_date']);
        $this->assertSame(self::TODAY, (string) $row['to_date']);
    }

    public function test_untick_keeps_the_typed_to_date_for_form_p(): void
    {
        $request = Request::create('/form_p/store', 'POST', [
            'work_level' => ['Mettur TPS'],
            'work_date_from' => ['2020-01-01'],
            'work_date_to' => ['2022-01-01'],
            'work_to_till_date' => ['0'],
        ]);

        $row = $this->invokePrivate($this->controller(), 'mapWorkExperienceRow', [$request, 0, 'P']);

        $this->assertSame(0, $row['work_to_till_date']);
        $this->assertSame('2022-01-01', substr((string) $row['to_date'], 0, 10));
    }
}
