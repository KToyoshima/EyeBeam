export interface ComparedLine {
    kind: 'same' | 'added' | 'removed' | 'skipped';
    text: string;
}

const numberOfLinesAround = 3;

function splitLines(content: string): string[] {
    return content.replace(/\r?\n$/, '').split(/\r?\n/);
}

/** Lists what was added and removed, with a few lines around each change. */
export function compareLines(contentBefore: string | null, contentAfter: string): ComparedLine[] {
    const linesAfter = splitLines(contentAfter);

    return contentBefore === null
        ? linesAfter.map((text) => ({ kind: 'added', text }))
        : leaveOutDistantLines(findChanges(splitLines(contentBefore), linesAfter));
}

/** Finds the longest list of lines that both contents share. The others were added or removed. */
function findChanges(linesBefore: string[], linesAfter: string[]): ComparedLine[] {
    // lengths[before][after] is the number of shared lines from these two lines on.
    const lengths = Array.from({ length: linesBefore.length + 1 }, () => new Uint32Array(linesAfter.length + 1));

    for (let before = linesBefore.length - 1; before >= 0; before--) {
        for (let after = linesAfter.length - 1; after >= 0; after--) {
            lengths[before]![after] = linesBefore[before] === linesAfter[after]
                ? lengths[before + 1]![after + 1]! + 1
                : Math.max(lengths[before + 1]![after]!, lengths[before]![after + 1]!);
        }
    }

    const comparedLines: ComparedLine[] = [];
    let before = 0;
    let after = 0;

    while (before < linesBefore.length || after < linesAfter.length) {
        if (before < linesBefore.length && linesBefore[before] === linesAfter[after]) {
            comparedLines.push({ kind: 'same', text: linesBefore[before]! });
            before++;
            after++;
        } else if (after === linesAfter.length || (before < linesBefore.length && lengths[before + 1]![after]! >= lengths[before]![after + 1]!)) {
            comparedLines.push({ kind: 'removed', text: linesBefore[before]! });
            before++;
        } else {
            comparedLines.push({ kind: 'added', text: linesAfter[after]! });
            after++;
        }
    }

    return comparedLines;
}

function leaveOutDistantLines(comparedLines: ComparedLine[]): ComparedLine[] {
    const shownLines: ComparedLine[] = [];

    comparedLines.forEach((line, position) => {
        const linesAround = comparedLines.slice(Math.max(0, position - numberOfLinesAround), position + numberOfLinesAround + 1);

        if (linesAround.some((lineAround) => lineAround.kind !== 'same')) {
            shownLines.push(line);
        } else if (shownLines.at(-1)?.kind !== 'skipped') {
            shownLines.push({ kind: 'skipped', text: '...' });
        }
    });

    return shownLines;
}
