import { describe, expect, test } from 'vitest';
import { compareLines } from '../src/compareLines';

describe('the comparison of a file', () => {
    test('every line of a new file is added', () => {
        expect(compareLines(null, 'first\nsecond\n')).toEqual([{ kind: 'added', text: 'first' }, { kind: 'added', text: 'second' }]);
    });

    test('changes are shown with a few lines around them', () => {
        const numbers = Array.from({ length: 12 }, (_, position) => `line ${position + 1}`);
        const contentAfter = numbers.flatMap((line) => line === 'line 6' ? ['changed', 'extra'] : [line]).join('\r\n');

        expect(compareLines(numbers.join('\n'), contentAfter).map((line) => `${line.kind}: ${line.text}`)).toEqual([
            'skipped: ...', 'same: line 3', 'same: line 4', 'same: line 5', 'removed: line 6', 'added: changed', 'added: extra',
            'same: line 7', 'same: line 8', 'same: line 9', 'skipped: ...',
        ]);
    });
});
