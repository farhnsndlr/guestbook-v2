export async function saveTeamAttendance(
    ids: string[],
    bulk: boolean,
    write: (ids: string[]) => Promise<boolean>,
    onSaved: (ids: string[]) => void,
): Promise<number> {
    let completed = 0;

    // ponytail: single-write API can partially save; enable bulk only with atomic backend support.
    for (const batch of bulk ? [ids] : ids.map((id) => [id])) {
        if (!(await write(batch))) {
            break;
        }

        completed += batch.length;
        onSaved(batch);
    }

    return completed;
}
