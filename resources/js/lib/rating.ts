/** Keyboard handling for a 1–5 star rating input (ARIA radio-group pattern). */
export function onRatingKey(
    key: string,
    current: number,
    set: (next: number) => void,
): void {
    if (key === 'ArrowLeft' || key === 'ArrowDown') {
        set(Math.max(1, current - 1));
    } else if (key === 'ArrowRight' || key === 'ArrowUp') {
        set(Math.min(5, current + 1));
    } else if (key === 'Home') {
        set(1);
    } else if (key === 'End') {
        set(5);
    }
}
