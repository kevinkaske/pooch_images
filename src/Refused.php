<?php
declare(strict_types=1);

namespace PoochImages;

use RuntimeException;

/**
 * An image that can't be saved: too large, not an image of an allowed type, or an upload
 * that didn't arrive. The message is written for the person uploading, so it's safe to
 * show them.
 */
final class Refused extends RuntimeException
{
}
