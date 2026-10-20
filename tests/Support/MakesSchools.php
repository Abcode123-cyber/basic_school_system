<?php

namespace Tests\Support;

use App\Models\Guardian;
use App\Models\School;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\SchoolProvisioner;
use App\Services\StudentRegistrar;
use App\Support\CurrentSchool;
use Illuminate\Support\Str;

trait MakesSchools
{
    protected int $seq = 0;

    protected function makeUser(?string $name = null): User
    {
        $this->seq++;
        $user = new User(['name' => $name ?? 'User '.$this->seq, 'email' => 'user'.$this->seq.'-'.uniqid().'@example.test', 'password' => 'Password12345']);
        $user->save();

        return $user->fresh();
    }

    /** @return array{0:School,1:User} school and its administrator */
    protected function makeSchool(string $name = 'Alpha School', ?string $slug = null): array
    {
        $admin = $this->makeUser('Admin of '.$name);
        $school = app(SchoolProvisioner::class)->create(['name' => $name, 'slug' => $slug ?? Str::slug($name)], $admin);
        app(CurrentSchool::class)->clear();

        return [$school, $admin];
    }

    protected function memberWithRole(School $school, string $roleKey): User
    {
        app(CurrentSchool::class)->clear();
        $user = $this->makeUser(ucfirst($roleKey).' at '.$school->name);
        app(SchoolProvisioner::class)->addMember($school, $user, [$roleKey]);

        return $user;
    }

    /** Current session + term + classes "Primary 1" (arms A,B) and "Primary 2" (arm A). */
    protected function makeAcademics(School $school): array
    {
        $session = $school->sessions()->create(['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-30']);
        $session->forceFill(['current_marker' => $school->id])->save();
        $term = $school->terms()->create(['academic_session_id' => $session->id, 'name' => 'First Term', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15']);
        $term->forceFill(['current_marker' => $school->id])->save();
        $p1 = $school->classes()->create(['name' => 'Primary 1', 'sort_order' => 1]);
        $p2 = $school->classes()->create(['name' => 'Primary 2', 'sort_order' => 2]);
        $a = $school->arms()->create(['class_id' => $p1->id, 'name' => 'A']);
        $b = $school->arms()->create(['class_id' => $p1->id, 'name' => 'B']);
        $p2a = $school->arms()->create(['class_id' => $p2->id, 'name' => 'A']);

        return compact('session', 'term', 'p1', 'p2', 'a', 'b', 'p2a');
    }

    protected function makeStudent(School $school, array $attrs = [], ?array $placement = null, ?User $actor = null): Student
    {
        $this->seq++;
        $actor ??= $school->memberships()->first()->user;
        $s = app(StudentRegistrar::class)->register($school, $attrs + ['first_name' => 'Stu'.$this->seq, 'last_name' => 'Dent'.$this->seq], $placement, $actor);
        app(CurrentSchool::class)->clear();

        return $s;
    }

    protected function makeGuardian(School $school, array $attrs = []): Guardian
    {
        app(CurrentSchool::class)->clear();
        $this->seq++;
        $g = $school->guardians()->create($attrs + ['first_name' => 'Gu'.$this->seq, 'last_name' => 'Ardian'.$this->seq]);

        return $g;
    }

    protected function makeStaff(School $school, array $attrs = []): StaffProfile
    {
        app(CurrentSchool::class)->clear();
        $this->seq++;

        return $school->staff()->create($attrs + ['staff_number' => 'T'.$this->seq, 'first_name' => 'Staff'.$this->seq, 'last_name' => 'Member'.$this->seq]);
    }

    protected function platformUser(string $role = 'owner'): User
    {
        $u = $this->makeUser(ucfirst($role).' Staff');
        $u->forceFill(['is_platform_admin' => true, 'platform_role' => $role])->save();

        return $u->fresh();
    }

    protected function pw(array $extra = []): array
    {
        return ['current_password' => 'Password12345'] + $extra;
    }

    protected function url(School $school, string $path = ''): string
    {
        return "/schools/{$school->slug}".($path ? '/'.ltrim($path, '/') : '');
    }
}
