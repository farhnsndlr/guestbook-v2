<?php

namespace App\Enums;

enum LeadershipCorrespondenceStatus: string
{
    case Submitted = 'Submitted';
    case UnderSecretaryReview = 'Under Secretary Review';
    case Verified = 'Verified';
    case Approved = 'Approved';
    case ForwardedToLeadership = 'Forwarded to Leadership';
    case Responded = 'Responded';
    case Completed = 'Completed';
    case UnderReview = 'Under Review';
    case NeedsRevision = 'Needs Revision';
    case Rejected = 'Rejected';
    case Cancelled = 'Cancelled';
}
