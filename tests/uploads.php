<?php
declare(strict_types=1);

//Stand-ins for PHP's upload functions, which only accept files from a real HTTP upload.
//Images calls them without a namespace, so these are used instead. A test lists its
//uploads in $GLOBALS['uploads'], as the file => whether moving it works.

namespace PoochImages;

function is_uploaded_file(string $file): bool
{
	return isset($GLOBALS['uploads'][$file]);
}

function move_uploaded_file(string $from, string $to): bool
{
	return ($GLOBALS['uploads'][$from] ?? false) && rename($from, $to);
}
