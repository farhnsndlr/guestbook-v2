<?php

namespace App\Enums;

enum PermissionName: string
{
    // User Management
    case USERS_VIEW = 'users.view';
    case USERS_CREATE = 'users.create';
    case USERS_EDIT = 'users.edit';
    case USERS_DELETE = 'users.delete';

    // Role & Permission Management
    case ROLES_VIEW = 'roles.view';
    case ROLES_MANAGE = 'roles.manage';

    // Master Data
    case MASTER_DATA_VIEW = 'master-data.view';
    case MASTER_DATA_MANAGE = 'master-data.manage';

    // Service Ownership Management
    case SERVICES_STAFF_MAP = 'services.staff.map';
    case SERVICES_OWNERSHIP_MANAGE = 'services.ownership.manage';
    case SERVICES_OWNERSHIP_OVERRIDE = 'services.ownership.override';

    // Team Management
    case TEAMS_VIEW = 'teams.view';
    case TEAMS_CREATE = 'teams.create';
    case TEAMS_UPDATE = 'teams.update';
    case TEAMS_MANAGE_MEMBERS = 'teams.manage-members';
    case TEAMS_MANAGE_SERVICES = 'teams.manage-services';

    case TeamAttendancesView = 'team-attendances.view';
    case TeamAttendancesManage = 'team-attendances.manage';
    case TeamAttendancesExport = 'team-attendances.export';

    // Visitor Management
    case VISITORS_VIEW = 'visitors.view';
    case VISITORS_CREATE = 'visitors.create';
    case VISITORS_EDIT = 'visitors.edit';
    case VISITORS_DELETE = 'visitors.delete';

    // Appointment Management
    case APPOINTMENTS_VIEW = 'appointments.view';
    case APPOINTMENTS_CREATE = 'appointments.create';
    case APPOINTMENTS_REVIEW = 'appointments.review';
    case APPOINTMENTS_RESCHEDULE = 'appointments.reschedule';
    case APPOINTMENTS_CANCEL = 'appointments.cancel';
    case APPOINTMENTS_LETTER_UPLOAD = 'appointments.letter.upload';

    // Verification
    case VERIFICATION_VIEW = 'verification.view';
    case VERIFICATION_VERIFY = 'verification.verify';

    // Visitor Service & Operations
    case VISITOR_SERVICE_MANAGE = 'visitor-service.manage';
    case VISITOR_SERVICE_CHECK_IN = 'visitor-service.check-in';
    case VISITS_ASSIGN = 'visits.assign';
    case APPOINTMENTS_ASSIGN = 'appointments.assign';
    case APPOINTMENTS_ASSIGNMENT_MANAGE = 'appointments.assignment.manage';
    case ASSIGNMENT_HISTORY_VIEW = 'assignment-history.view';
    case VISITS_LETTER_UPLOAD = 'visits.letter.upload';

    // Feedback
    case FEEDBACK_VIEW = 'feedback.view';
    case FEEDBACK_CREATE = 'feedback.create';
    case FEEDBACK_DELETE = 'feedback.delete';

    // Dashboard & Monitoring
    case DASHBOARD_VIEW = 'dashboard.view';
    case MONITORING_VIEW = 'monitoring.view';

    // Settings
    case SETTINGS_VIEW = 'settings.view';
    case SETTINGS_MANAGE = 'settings.manage';
    case GoogleCalendarManage = 'google-calendar.manage';

    // Service Hours Management
    case SERVICE_HOURS_VIEW = 'service-hours.view';
    case SERVICE_HOURS_MANAGE = 'service-hours.manage';

    case LeadershipCorrespondenceView = 'leadership-correspondence.view';
    case LeadershipCorrespondenceVerify = 'leadership-correspondence.verify';
    case LeadershipCorrespondenceApprove = 'leadership-correspondence.approve';
    case LeadershipCorrespondenceReject = 'leadership-correspondence.reject';
    case LeadershipCorrespondenceForward = 'leadership-correspondence.forward';
    case LeadershipCorrespondenceComplete = 'leadership-correspondence.complete';
    case LeadershipCorrespondenceExport = 'leadership-correspondence.export';
    case LeadershipCorrespondenceManage = 'leadership-correspondence.manage';

    /**
     * Get all permission values as an array.
     *
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get the group name for this permission.
     */
    public function group(): string
    {
        return match ($this) {
            self::TeamAttendancesView, self::TeamAttendancesManage, self::TeamAttendancesExport => 'Team Attendance',
            self::USERS_VIEW, self::USERS_CREATE, self::USERS_EDIT, self::USERS_DELETE => 'User Management',
            self::ROLES_VIEW, self::ROLES_MANAGE => 'Role Management',
            self::MASTER_DATA_VIEW, self::MASTER_DATA_MANAGE, self::SERVICES_STAFF_MAP, self::SERVICES_OWNERSHIP_MANAGE, self::SERVICES_OWNERSHIP_OVERRIDE => 'Master Data',
            self::TEAMS_VIEW, self::TEAMS_CREATE, self::TEAMS_UPDATE, self::TEAMS_MANAGE_MEMBERS, self::TEAMS_MANAGE_SERVICES => 'Team Management',
            self::VISITORS_VIEW, self::VISITORS_CREATE, self::VISITORS_EDIT, self::VISITORS_DELETE => 'Visitor Management',
            self::APPOINTMENTS_VIEW, self::APPOINTMENTS_CREATE, self::APPOINTMENTS_REVIEW, self::APPOINTMENTS_RESCHEDULE, self::APPOINTMENTS_CANCEL, self::APPOINTMENTS_LETTER_UPLOAD => 'Appointment Management',
            self::VERIFICATION_VIEW, self::VERIFICATION_VERIFY => 'Verification',
            self::VISITOR_SERVICE_MANAGE, self::VISITOR_SERVICE_CHECK_IN, self::VISITS_ASSIGN, self::APPOINTMENTS_ASSIGN, self::APPOINTMENTS_ASSIGNMENT_MANAGE, self::ASSIGNMENT_HISTORY_VIEW, self::VISITS_LETTER_UPLOAD => 'Visitor Service',
            self::FEEDBACK_VIEW, self::FEEDBACK_CREATE, self::FEEDBACK_DELETE => 'Feedback',
            self::DASHBOARD_VIEW => 'Dashboard',
            self::MONITORING_VIEW => 'Monitoring',
            self::SETTINGS_VIEW, self::SETTINGS_MANAGE, self::GoogleCalendarManage => 'Settings',
            self::SERVICE_HOURS_VIEW, self::SERVICE_HOURS_MANAGE => 'Service Hours Management',
            self::LeadershipCorrespondenceView, self::LeadershipCorrespondenceVerify, self::LeadershipCorrespondenceApprove, self::LeadershipCorrespondenceReject, self::LeadershipCorrespondenceForward, self::LeadershipCorrespondenceComplete, self::LeadershipCorrespondenceExport, self::LeadershipCorrespondenceManage => 'Leadership Correspondence',
        };
    }
}
