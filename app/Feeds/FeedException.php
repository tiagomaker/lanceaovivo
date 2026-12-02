<?php

namespace App\Feeds;

use RuntimeException;

/** A source could not be reached or answered with something unusable. The message is shown to the narrator. */
class FeedException extends RuntimeException {}
