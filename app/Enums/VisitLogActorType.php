<?php

namespace App\Enums;

enum VisitLogActorType: string
{
    case VISITOR = 'Visitor';
    case STAFF = 'Staff';
    case FRONT_OFFICE = 'Front Office';
    case ADMINISTRATOR = 'Administrator';
    case SYSTEM = 'System';
}
