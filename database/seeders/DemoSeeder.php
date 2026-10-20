<?php

namespace Database\Seeders;

use App\Http\Controllers\StaffRecordsController;
use App\Models\BackupRecord;
use App\Models\PlatformAnnouncement;
use App\Models\School;
use App\Models\SchoolStatusHistory;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use App\Services\GuardianLinker;
use App\Services\SchoolProvisioner;
use App\Services\StudentRegistrar;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Local demonstration data only (refuses to run in production). Safe to run repeatedly:
 * it does nothing if the demo school already exists.
 *
 *   Platform admin:  platform@example.test / Password12345
 *   School admin:    admin@pilot.example.test / Password12345
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoSeeder refuses to run in production.');

            return;
        }
        if (! School::where('slug', 'pilot-school')->exists()) {
            $this->seedPilotSchool();
        }
        $this->seedPlatformExtras();
    }

    /** More schools in other lifecycle states, a support request, an announcement and a backup record. Idempotent. */
    private function seedPlatformExtras(): void
    {
        if (School::where('slug', 'sunrise-academy')->exists()) {
            return;
        }
        $owner = User::where('email', 'platform@example.test')->first();
        $provisioner = app(SchoolProvisioner::class);
        $sunrise = $provisioner->create(['name' => 'Sunrise Academy', 'slug' => 'sunrise-academy', 'school_type' => 'nursery_primary', 'education_levels' => ['Nursery', 'Primary'], 'city' => 'Abuja', 'state' => 'FCT', 'status' => 'pending_setup', 'email' => 'office@sunrise.example.test'],
            User::firstOrCreate(['email' => 'head@sunrise.example.test'], ['name' => 'Bola Adeyemi', 'password' => 'Password12345']), $owner);
        $hill = $provisioner->create(['name' => 'Hillcrest College', 'slug' => 'hillcrest-college', 'school_type' => 'secondary', 'education_levels' => ['Junior Secondary', 'Senior Secondary'], 'city' => 'Kaduna', 'state' => 'Kaduna', 'phone' => '0803 000 1111'],
            User::firstOrCreate(['email' => 'principal@hillcrest.example.test'], ['name' => 'Musa Danjuma', 'password' => 'Password12345']), $owner);
        $hill->forceFill(['status' => 'suspended', 'suspended_at' => now()->subDays(3)])->save();
        SchoolStatusHistory::create(['school_id' => $hill->id, 'from_status' => 'active', 'to_status' => 'suspended', 'reason' => 'Term fees arrangement under review', 'actor_id' => $owner?->id]);

        $pilot = School::where('slug', 'pilot-school')->first();
        if ($pilot) {
            $reporter = User::where('email', 'admin@pilot.example.test')->first();
            $t = SupportTicket::create(['school_id' => $pilot->id, 'subject' => 'Arm B is missing from Primary 2', 'description' => 'We added Primary 2 B but it does not appear when promoting students.', 'category' => 'problem', 'priority' => 'normal', 'status' => 'open', 'reported_by' => $reporter?->id]);
            SupportTicketEvent::create(['support_ticket_id' => $t->id, 'actor_id' => $reporter?->id, 'actor_side' => 'school', 'type' => 'created', 'visible_to_school' => true, 'body' => $t->description]);
        }
        PlatformAnnouncement::create(['title' => 'Scheduled maintenance', 'body' => 'The platform will be briefly unavailable on Sunday between 1am and 2am.', 'severity' => 'warning', 'audience' => 'all', 'status' => 'published', 'starts_at' => now(), 'ends_at' => now()->addDays(14), 'created_by' => $owner?->id]);
        BackupRecord::create(['taken_at' => now()->subDays(2), 'kind' => 'full', 'status' => 'success', 'location' => 'XAMPP local export (demo entry)', 'recorded_by' => $owner?->id]);
    }

    private function seedPilotSchool(): void
    {

        DB::transaction(function () {
            $platform = User::firstOrNew(['email' => 'platform@example.test']);
            $platform->fill(['name' => 'Platform Admin', 'password' => 'Password12345']);
            $platform->is_platform_admin = true;
            $platform->platform_role = 'owner';
            $platform->save();

            $admin = User::firstOrCreate(['email' => 'admin@pilot.example.test'], ['name' => 'Ada Okafor', 'password' => 'Password12345']);
            $school = app(SchoolProvisioner::class)->create([
                'name' => 'Womigak International School', 'short_name' => 'Womigak', 'slug' => 'pilot-school', 'city' => 'Lagos', 'state' => 'Lagos',
                'motto' => 'Knowledge with character', 'primary_color' => '#1f5fbf', 'phone' => '0800 000 0000', 'email' => 'info@pilot.example.test',
            ], $admin);

            $session = $school->sessions()->create(['name' => '2026/2027', 'starts_on' => '2026-09-14', 'ends_on' => '2027-07-23']);
            $session->forceFill(['current_marker' => $school->id])->save();
            $term = $school->terms()->create(['academic_session_id' => $session->id, 'name' => 'First Term', 'starts_on' => '2026-09-14', 'ends_on' => '2026-12-18']);
            $term->forceFill(['current_marker' => $school->id])->save();
            $school->terms()->create(['academic_session_id' => $session->id, 'name' => 'Second Term', 'starts_on' => '2027-01-11', 'ends_on' => '2027-04-02']);

            $primary = $school->levels()->create(['name' => 'Primary', 'sort_order' => 1]);
            $classes = [];
            foreach (['Primary 1', 'Primary 2', 'Primary 3', 'Primary 4'] as $i => $name) {
                $c = $school->classes()->create(['name' => $name, 'sort_order' => $i + 1, 'school_level_id' => $primary->id]);
                foreach (['A', 'B'] as $arm) {
                    $school->arms()->create(['class_id' => $c->id, 'name' => $arm]);
                }
                $classes[] = $c;
            }
            foreach (['Mathematics', 'English Language', 'Basic Science', 'Social Studies'] as $s) {
                $school->subjects()->create(['name' => $s]);
            }
            $teaching = $school->departments()->create(['name' => 'Teaching']);
            $school->departments()->create(['name' => 'Administration']);
            $cat = $school->staffCategories()->create(['name' => 'Teaching staff']);
            $school->staffCategories()->create(['name' => 'Non-teaching staff']);

            $registrar = app(StudentRegistrar::class);
            $linker = app(GuardianLinker::class);
            $firstNames = ['Amina', 'Chinedu', 'Folake', 'Ibrahim', 'Ngozi', 'Tunde', 'Zainab', 'Emeka', 'Halima', 'Segun', 'Blessing', 'Musa'];
            $lastNames = ['Bello', 'Okonkwo', 'Adeyemi', 'Lawal', 'Eze', 'Balogun', 'Yusuf', 'Nwosu'];
            $n = 0;
            foreach ($classes as $ci => $class) {
                $arms = $class->arms()->get();
                for ($k = 0; $k < 6; $k++) {
                    $n++;
                    $student = $registrar->register($school, [
                        'first_name' => $firstNames[$n % count($firstNames)], 'last_name' => $lastNames[($n * 3) % count($lastNames)],
                        'gender' => $n % 2 ? 'Female' : 'Male', 'date_of_birth' => (2020 - $ci - 6).'-0'.(1 + $n % 9).'-1'.($n % 9),
                    ], ['academic_session_id' => $session->id, 'class_id' => $class->id, 'class_arm_id' => $arms[$k % 2]->id], $admin);
                    if ($n % 5 !== 0) {
                        $g = $school->guardians()->create(['first_name' => 'Parent', 'last_name' => $student->last_name, 'phone' => '0803'.str_pad((string) (1000000 + $n), 7, '0', STR_PAD_LEFT)]);
                        $linker->link($student, $g, ['relationship' => $n % 2 ? 'Mother' : 'Father', 'is_primary' => true], $admin);
                    }
                }
            }

            foreach ([['Grace', 'Ibe', 'Mathematics Teacher'], ['Samuel', 'Danjuma', 'English Teacher'], ['Kemi', 'Ajayi', 'School Secretary']] as $i => [$f, $l, $job]) {
                $staff = $school->staff()->create(['staff_number' => 'STF/26/000'.($i + 1), 'first_name' => $f, 'last_name' => $l, 'gender' => $i === 1 ? 'Male' : 'Female']);
                StaffRecordsController::openEmployment($school, $staff, [
                    'job_title' => $job, 'department_id' => $i < 2 ? $teaching->id : null, 'staff_category_id' => $cat->id, 'employment_type' => 'full_time', 'starts_on' => '2024-09-01',
                ], $admin);
            }
        });
    }
}
