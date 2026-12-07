<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * A walk's `{= expr }` or `expect value` could not be worked out (v0.47.0): a name the walk never saved, text where a
 * number was needed, a division by zero. The message is a plain sentence naming the expression; an engine records it
 * as the step's failure, never as a pass and never by typing the raw `{= }` text.
 */
final class BwlExpressionFailed extends \RuntimeException {}
