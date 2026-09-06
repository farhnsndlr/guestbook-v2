export type NotificationItem = {
    id: string;
    title: string;
    message: string;
    type: string;
    created_at: string | null;
    created_at_human: string | null;
    read_at: string | null;
    read_url: string;
};

export type NotificationData = {
    unread_count: number;
    items: NotificationItem[];
};
