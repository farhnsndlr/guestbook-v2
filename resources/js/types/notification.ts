export type NotificationItem = {
    id: string;
    title: string;
    message: string;
    url: string | null;
    type: string;
    created_at: string | null;
    read_url: string;
};

export type NotificationData = {
    unread_count: number;
    items: NotificationItem[];
};
