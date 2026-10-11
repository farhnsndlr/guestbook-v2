import type { PaginationLink } from '@/types';

export const correspondenceStatuses = [
    'Submitted',
    'Under Secretary Review',
    'Verified',
    'Approved',
    'Forwarded to Leadership',
    'Responded',
    'Completed',
    'Under Review',
    'Needs Revision',
    'Rejected',
    'Cancelled',
] as const;

export type CorrespondenceStatus = (typeof correspondenceStatuses)[number];
export type CorrespondenceSubjectType = 'visit' | 'appointment';

type CorrespondenceSubject = {
    id: string;
    purpose?: string | null;
    notes?: string | null;
    visitor: {
        name: string;
        email?: string | null;
        phone?: string | null;
        institution_name?: string | null;
    };
    service: { name: string };
    assignment_letter?: {
        file_name: string;
        file_size: number;
    } | null;
};

export type LeadershipCorrespondence = {
    id: string;
    visit_id: string | null;
    appointment_id: string | null;
    status: CorrespondenceStatus;
    submitted_at: string;
    decided_at: string | null;
    decision_reason?: string | null;
    public_notes?: string | null;
    public_response?: string | null;
    internal_response?: string | null;
    visit?: CorrespondenceSubject | null;
    appointment?: CorrespondenceSubject | null;
    logs?: Array<{
        id: number;
        event: string;
        from_status?: CorrespondenceStatus | null;
        to_status: CorrespondenceStatus;
        actor?: { name: string } | null;
        reason?: string | null;
        public_notes?: string | null;
        public_response?: string | null;
        internal_response?: string | null;
        created_at: string;
    }>;
};

export type CorrespondencePage = {
    data: LeadershipCorrespondence[];
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
};

export type CorrespondenceCapabilities = Partial<
    Record<
        | 'verify'
        | 'approve'
        | 'reject'
        | 'requestRevision'
        | 'forwardToLeadership'
        | 'recordResponse'
        | 'complete'
        | 'export',
        boolean
    >
>;
