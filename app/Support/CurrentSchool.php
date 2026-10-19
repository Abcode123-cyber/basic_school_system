<?php

namespace App\Support;

use App\Models\School;
use App\Models\SchoolMembership;

/**
 * Holds the school (tenant) and membership resolved for the current request.
 */
class CurrentSchool
{
    public ?School $school = null;

    public ?SchoolMembership $membership = null;

    /** @var array<string,true> */
    protected array $permissions = [];

    public function set(School $school, SchoolMembership $membership, array $permissions): void
    {
        $this->school = $school;
        $this->membership = $membership;
        $this->permissions = array_fill_keys($permissions, true);
    }

    public function clear(): void
    {
        $this->school = null;
        $this->membership = null;
        $this->permissions = [];
    }

    public function has(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    public function permissions(): array
    {
        return array_keys($this->permissions);
    }

    public function id(): ?int
    {
        return $this->school?->id;
    }
}
