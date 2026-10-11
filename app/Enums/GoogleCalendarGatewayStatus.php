<?php

namespace App\Enums;

enum GoogleCalendarGatewayStatus: string
{
    case Success = 'success';
    case NotFound = 'not_found';
    case Conflict = 'conflict';
    case ReconnectRequired = 'reconnect_required';
    case TransientFailure = 'transient_failure';
    case PermanentFailure = 'permanent_failure';
    case UnknownMutation = 'unknown_mutation';
}
