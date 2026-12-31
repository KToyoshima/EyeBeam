<?php

namespace EyeBeam\CodeChanges;

use RuntimeException;

/**
 * Explains to the person why their drafts cannot be written to the code.
 */
class CodeChangeProblem extends RuntimeException {}
