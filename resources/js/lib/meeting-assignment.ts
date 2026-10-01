type AssignmentFields = {
    team_id: string | null;
    staff_id: string | null;
    assigned_at: string | null;
};

export function assignmentStatus(assignment: AssignmentFields): string {
    if (assignment.team_id && assignment.staff_id && assignment.assigned_at) {
        return 'Ditugaskan';
    }

    if (assignment.staff_id && !assignment.team_id) {
        return 'Penugasan lama (legacy)';
    }

    return assignment.team_id || assignment.staff_id
        ? 'Penugasan belum lengkap'
        : 'Belum ditugaskan';
}

export function requiresAssignmentReason(
    assignment: AssignmentFields,
    teamId: string,
    staffId: string,
): boolean {
    return Boolean(
        (assignment.team_id || assignment.staff_id) &&
        (teamId !== assignment.team_id || staffId !== assignment.staff_id),
    );
}
