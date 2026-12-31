<?php

namespace EyeBeam\Drafts;

/**
 * Something about a draft that the person should know.
 */
final readonly class DraftProblem
{
    /**
     * @param  bool  $isBlocking  Whether the draft cannot be used until this is solved.
     */
    public function __construct(
        public string $draftId,
        public string $explanation,
        public bool $isBlocking = true,
    ) {}
}
