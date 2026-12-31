<?php

namespace EyeBeam\AiTools;

use RuntimeException;

/**
 * Explains to an AI tool why its request could not be done.
 */
class ToolProblem extends RuntimeException {}
