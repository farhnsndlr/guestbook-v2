// Self-check for onRatingKey: run with `npx tsx resources/js/lib/rating.test.ts`.
import assert from 'node:assert/strict';
import { onRatingKey } from './rating';

function step(key: string, from: number): number {
    let out = from;
    onRatingKey(key, from, (n) => {
        out = n;
    });

    return out;
}

assert.equal(step('ArrowRight', 1), 2);
assert.equal(step('ArrowUp', 5), 5); // capped at 5
assert.equal(step('ArrowLeft', 3), 2);
assert.equal(step('ArrowDown', 1), 1); // floored at 1
assert.equal(step('Home', 4), 1);
assert.equal(step('End', 2), 5);
// Unrelated keys leave the rating unchanged.
assert.equal(step('Tab', 3), 3);

console.log('rating.test: OK');
