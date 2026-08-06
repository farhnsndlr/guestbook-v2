<?php

namespace App\Enums;

enum AppointmentLogActorType: string
{
    case VISITOR = 'Visitor';
    case STAFF = 'Staff';
    case FRONT_OFFICE = 'Front Office';
    case SYSTEM = 'System';
}
