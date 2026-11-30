<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\PatientPrescriptionItem;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * A final prescription is never modified or deleted by any application write: not through the screens, not through the services, not through the
 * models, and not through bulk Eloquent queries (which never fire model events). A refused call changes nothing at all.
 */
class PrescriptionImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $drUser;

    private Patient $patient;

    private PatientPrescription $final;

    private PatientPrescription $superseded;

    private PatientPrescription $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $dr = Doctor::factory()->create(['user_id' => $this->drUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $dr->id]);

        $line = ['drug' => 'Amoxicillin 500', 'dose_amount' => '1', 'dose_unit' => 'tablet', 'frequency_code' => 'tds', 'duration_value' => '5'];
        $make = fn (array $items, array $over = []) => $this->actingAs($this->drUser)->post($this->url('/prescriptions'), ['prescribed_on' => today()->toDateString(), 'diagnosis' => 'Pulpitis', 'items' => $items] + $over);

        $make([$line, ['drug' => 'Paracetamol', 'dosage' => '1', 'frequency_code' => 'prn']], ['action' => 'final'])->assertSessionHasNoErrors();
        $this->superseded = PatientPrescription::latest('id')->firstOrFail();
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$this->superseded->id}/correct"), ['reason' => 'Dose was wrong'])->assertSessionHasNoErrors();
        $v2 = PatientPrescription::where('supersedes_id', $this->superseded->id)->firstOrFail();
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v2->id}/finalize"))->assertSessionHasNoErrors();
        $this->final = $v2->fresh();
        $this->superseded->refresh();

        $make([['drug' => 'Draft drug']])->assertSessionHasNoErrors();
        $this->draft = PatientPrescription::latest('id')->firstOrFail();
        $this->assertSame(['superseded', 'final', 'draft'], [$this->superseded->status, $this->final->status, $this->draft->status]);
    }

    private function url(string $path = ''): string
    {
        return '/patients/'.$this->patient->id.'/records'.$path;
    }

    /** Everything that matters about every prescription and line, so "nothing changed" can be proven exactly. */
    private function state(): array
    {
        return [
            DB::table('patient_prescriptions')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('patient_prescription_items')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    private function refused(callable $attempt, string $what): void
    {
        $before = $this->state();
        try {
            $attempt();
            $this->fail("{$what} was allowed");
        } catch (LogicException) {
            $this->assertTrue(true);
        }
        $this->assertSame($before, $this->state(), "{$what} changed data although it was refused");
    }

    // ═══ bulk queries on prescriptions ═══

    public function test_bulk_updates_that_could_reach_a_final_or_superseded_prescription_are_refused_without_any_effect(): void
    {
        foreach ([$this->final, $this->superseded] as $rx) {
            $this->refused(fn () => PatientPrescription::query()->whereKey($rx->id)->update(['diagnosis' => 'tampered']), 'whereKey()->update() on '.$rx->status);
            $this->refused(fn () => PatientPrescription::query()->where('patient_id', $this->patient->id)->where('id', $rx->id)->update(['advice' => 'x']), 'where()->update() on '.$rx->status);
        }
        // one query that covers the draft AND the final ones changes nothing, not even the draft
        $this->refused(fn () => PatientPrescription::query()->update(['diagnosis' => 'everything']), 'update() over all prescriptions');
        $this->refused(fn () => PatientPrescription::query()->where('patient_id', $this->patient->id)->update(['advice' => 'everything']), 'update() over a patient\'s prescriptions');
        $this->refused(fn () => PatientPrescription::withTrashed()->update(['advice' => 'all, including trashed']), 'withTrashed()->update()');
        $this->refused(fn () => PatientPrescription::query()->whereKey($this->final->id)->increment('version'), 'increment() on a final prescription');
        $this->refused(fn () => PatientPrescription::query()->whereKey($this->final->id)->decrement('version'), 'decrement() on a final prescription');
        $this->refused(fn () => PatientPrescription::query()->whereKey($this->draft->id)->increment('version'), 'increment() of the version, even on a draft');
        $this->refused(fn () => PatientPrescription::query()->whereKey($this->final->id)->touch(), 'touch() on a final prescription');
        $this->refused(fn () => PatientPrescription::upsert([['id' => $this->final->id, 'patient_id' => $this->patient->id, 'branch_id' => $this->final->branch_id, 'prescribed_on' => today()->toDateString(), 'diagnosis' => 'upserted']], ['id'], ['diagnosis']), 'upsert()');
        $this->refused(fn () => PatientPrescription::query()->truncate(), 'truncate()');
        $this->refused(fn () => PatientPrescriptionItem::query()->truncate(), 'lines truncate()');
        $this->refused(fn () => PatientPrescriptionItem::query()->where('patient_prescription_id', $this->final->id)->increment('position'), 'lines increment()');
    }

    public function test_bulk_deletes_that_could_reach_a_final_or_superseded_prescription_are_refused_without_any_effect(): void
    {
        foreach ([$this->final, $this->superseded] as $rx) {
            $this->refused(fn () => PatientPrescription::query()->whereKey($rx->id)->delete(), 'whereKey()->delete() on '.$rx->status);
            $this->refused(fn () => PatientPrescription::query()->whereKey($rx->id)->forceDelete(), 'whereKey()->forceDelete() on '.$rx->status);
            $this->refused(fn () => PatientPrescription::withTrashed()->whereKey($rx->id)->forceDelete(), 'withTrashed()->forceDelete() on '.$rx->status);
        }
        $this->refused(fn () => PatientPrescription::query()->delete(), 'delete() over all prescriptions');
        $this->refused(fn () => PatientPrescription::query()->forceDelete(), 'forceDelete() over all prescriptions');
        $this->refused(fn () => PatientPrescription::destroy([$this->final->id, $this->draft->id]), 'destroy() with a final id in the list');
    }

    public function test_the_lifecycle_columns_cannot_be_written_in_bulk_even_on_a_draft(): void
    {
        foreach (['status' => 'final', 'finalized_at' => now(), 'finalized_by' => $this->drUser->id, 'version' => 9, 'supersedes_id' => $this->final->id, 'superseded_at' => now()] as $column => $value) {
            $this->refused(fn () => PatientPrescription::query()->whereKey($this->draft->id)->update([$column => $value]), "bulk write of {$column}");
        }
        // a draft is still fully editable, in bulk or one by one (that is what a draft is)
        PatientPrescription::query()->whereKey($this->draft->id)->update(['diagnosis' => 'edited in bulk']);
        $this->assertSame('edited in bulk', $this->draft->fresh()->diagnosis);
        $this->draft->update(['advice' => 'edited on the model']);
        $this->assertSame('edited on the model', $this->draft->fresh()->advice);
    }

    // ═══ bulk queries on lines ═══

    public function test_bulk_changes_to_the_lines_of_a_final_or_superseded_prescription_are_refused(): void
    {
        foreach ([$this->final, $this->superseded] as $rx) {
            $this->refused(fn () => PatientPrescriptionItem::query()->where('patient_prescription_id', $rx->id)->update(['drug' => 'tampered']), 'lines update on '.$rx->status);
            $this->refused(fn () => PatientPrescriptionItem::query()->where('patient_prescription_id', $rx->id)->delete(), 'lines delete on '.$rx->status);
            $this->refused(fn () => $rx->items()->delete(), 'items()->delete() on '.$rx->status);
            $this->refused(fn () => $rx->items()->update(['notes' => 'x']), 'items()->update() on '.$rx->status);
            $this->refused(fn () => PatientPrescriptionItem::query()->whereKey($rx->items()->first()->id)->delete(), 'one line delete on '.$rx->status);
            $this->refused(fn () => PatientPrescriptionItem::insert(['patient_prescription_id' => $rx->id, 'position' => 9, 'drug' => 'sneaked in']), 'insert() into '.$rx->status);
            $this->refused(fn () => PatientPrescriptionItem::insert([['patient_prescription_id' => $rx->id, 'position' => 9, 'drug' => 'a'], ['patient_prescription_id' => $this->draft->id, 'position' => 9, 'drug' => 'b']]), 'mixed insert() including '.$rx->status);
            $this->refused(fn () => PatientPrescriptionItem::insertOrIgnore(['patient_prescription_id' => $rx->id, 'position' => 9, 'drug' => 'sneaked in']), 'insertOrIgnore() into '.$rx->status);
            $this->refused(fn () => PatientPrescriptionItem::upsert([['id' => $rx->items()->first()->id, 'patient_prescription_id' => $rx->id, 'position' => 1, 'drug' => 'upserted']], ['id'], ['drug']), 'upsert() on '.$rx->status);
        }
        // one query over every line changes nothing, not even the draft's
        $this->refused(fn () => PatientPrescriptionItem::query()->update(['notes' => 'all lines']), 'update() over all lines');
        $this->refused(fn () => PatientPrescriptionItem::query()->delete(), 'delete() over all lines');
    }

    public function test_single_line_changes_through_the_model_are_refused_on_final_and_allowed_on_a_draft(): void
    {
        $line = $this->final->items()->first();
        $this->refused(fn () => $line->update(['drug' => 'changed']), 'line->update()');
        $this->refused(fn () => $line->delete(), 'line->delete()');
        $this->refused(fn () => $this->final->items()->create(['drug' => 'new line', 'position' => 9]), 'items()->create()');
        $this->refused(fn () => $this->final->items()->createMany([['drug' => 'a', 'position' => 8], ['drug' => 'b', 'position' => 9]]), 'items()->createMany()');

        $mine = $this->draft->items()->first();
        $mine->update(['notes' => 'ok']);
        $this->draft->items()->create(['drug' => 'second', 'position' => 2]);
        PatientPrescriptionItem::insert(['patient_prescription_id' => $this->draft->id, 'position' => 3, 'drug' => 'third']);
        $this->draft->items()->where('drug', 'third')->delete();
        $this->assertSame(['Draft drug', 'second'], $this->draft->items()->pluck('drug')->all());
    }

    // ═══ the model, as before ═══

    public function test_a_final_prescription_cannot_be_changed_deleted_touched_or_unfinalized_through_its_model(): void
    {
        $this->refused(fn () => $this->final->fresh()->update(['diagnosis' => 'x']), 'update()');
        $this->refused(fn () => $this->final->forceFill(['status' => 'draft'])->save(), 'unfinalize');
        $this->refused(fn () => $this->final->fresh()->forceFill(['version' => 5])->save(), 'version change');
        $this->travel(5)->minutes();   // touch() only writes when the clock has moved
        $this->refused(fn () => $this->final->fresh()->touch(), 'touch()');
        $this->refused(fn () => $this->final->fresh()->delete(), 'delete()');
        $this->refused(fn () => $this->final->fresh()->forceDelete(), 'forceDelete()');
        $this->refused(fn () => $this->superseded->fresh()->forceFill(['status' => 'final'])->save(), 'un-supersede');
        $this->refused(fn () => $this->superseded->fresh()->update(['diagnosis' => 'x']), 'update() of a superseded prescription');
        $this->refused(fn () => $this->superseded->fresh()->delete(), 'delete() of a superseded prescription');
    }

    public function test_the_only_changes_the_lifecycle_allows_still_work(): void
    {
        // draft -> final, and final -> superseded, through the service (one prescription, one transaction, audited)
        $service = app(\App\Services\PrescriptionService::class);
        $draft = $this->draft->fresh();
        $draft->items()->first()->update(['dose_amount' => 1, 'dosage' => '1 tab', 'frequency' => 'BD', 'duration' => '3 days']);
        $this->actingAs($this->drUser);
        $service->finalize($draft->fresh());
        $this->assertSame('final', $draft->fresh()->status);

        $copy = $service->startCorrection($draft->fresh(), 'Changing it');
        $service->finalize($copy);
        $this->assertSame(['superseded', 'final'], [$draft->fresh()->status, $copy->fresh()->status]);
        // and a discarded draft is soft-deleted through the model and in bulk
        $d2 = $service->startCorrection($copy->fresh(), 'Another change');
        $d2->delete();
        $this->assertNotNull($d2->fresh()?->deleted_at ?? PatientPrescription::withTrashed()->find($d2->id)?->deleted_at);
    }

    // ═══ every way the application writes, through the screens ═══

    public function test_no_screen_route_changes_or_removes_a_final_prescription_or_its_lines(): void
    {
        $before = $this->state();
        $payload = ['prescribed_on' => today()->toDateString(), 'items' => [['drug' => 'Tampered', 'dose_amount' => 1, 'frequency_code' => 'od', 'duration_value' => 1]]];
        foreach ([$this->final, $this->superseded] as $rx) {
            $this->actingAs($this->drUser)->put($this->url("/prescriptions/{$rx->id}"), $payload)->assertSessionHasErrors('prescription');
            $this->actingAs($this->drUser)->delete($this->url("/prescriptions/{$rx->id}"))->assertSessionHasErrors('prescription');
            $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/finalize"))->assertSessionHasErrors('prescription');
            $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$rx->id}/edit"))->assertRedirect();
        }
        $this->assertSame($before, $this->state());
        // Nothing but the prescription service (and the models' own guards) writes these tables: a new writer elsewhere fails here and must be reviewed.
        $writers = collect(glob(app_path('{*,*/*,*/*/*}.php'), GLOB_BRACE))
            ->filter(function ($f) {
                $src = (string) file_get_contents($f);

                return preg_match('/(PatientPrescription(Item)?::[^;\n]*->(update|delete|forceDelete|insert|insertOrIgnore|upsert|truncate|increment|decrement|restore|touch)\(|DB::table\([\'"]patient_prescription)/', $src) === 1
                    || (str_contains($src, 'PatientPrescription') && preg_match('/->items\(\)->(update|delete|insert|upsert|createMany|create|forceDelete)\(/', $src) === 1);
            })->map(fn ($f) => str_replace(app_path().'/', '', $f))->values()->all();
        $this->assertSame(['Services/PrescriptionService.php'], $writers, 'a new writer of prescriptions appeared: it must go through PrescriptionService');
    }
}
