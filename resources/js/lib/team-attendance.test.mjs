import assert from 'node:assert/strict';
import { saveTeamAttendance } from './team-attendance.ts';

const writes = [];
const saved = [];
assert.equal(
    await saveTeamAttendance(
        ['a', 'b', 'c'],
        false,
        async (ids) => {
            writes.push(ids);

            return ids[0] !== 'b';
        },
        (ids) => saved.push(...ids),
    ),
    1,
);
assert.deepEqual(writes, [['a'], ['b']]);
assert.deepEqual(saved, ['a']);

const bulkWrites = [];
assert.equal(
    await saveTeamAttendance(
        ['a', 'b'],
        true,
        async (ids) => {
            bulkWrites.push(ids);

            return true;
        },
        () => {},
    ),
    2,
);
assert.deepEqual(bulkWrites, [['a', 'b']]);

await assert.rejects(
    saveTeamAttendance(
        ['a'],
        false,
        async () => {
            throw new Error('offline');
        },
        () => assert.fail('Failed writes must not be marked saved'),
    ),
    /offline/,
);
console.log(
    'Team attendance: partial failure, atomic payload, network failure passed.',
);
