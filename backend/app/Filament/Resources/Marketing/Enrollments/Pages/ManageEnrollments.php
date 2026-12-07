<?php

namespace App\Filament\Resources\Marketing\Enrollments\Pages;

use App\Filament\Resources\Marketing\Enrollments\EnrollmentResource;
use Filament\Resources\Pages\ManageRecords;

class ManageEnrollments extends ManageRecords
{
    protected static string $resource = EnrollmentResource::class;

    public function getSubheading(): ?string
    {
        return 'Emails can\'t tell when a lead replies: when someone answers, log the call or email on the lead (that stops it), or press Stop here.';
    }
}
