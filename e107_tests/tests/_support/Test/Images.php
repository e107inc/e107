<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * Images a test stages as files, drawn with GD.
 */
trait Images
{
	/**
	 * A blank image of the given size in a format GD writes, as the bytes a file of it holds; the default size is the smallest that tells width from height.
	 *
	 * @param string $format png, jpeg, gif or webp
	 * @param int $width
	 * @param int $height
	 * @return string
	 */
	protected function image($format, $width = 2, $height = 1)
	{
		$image = imagecreatetruecolor($width, $height);

		ob_start();
		call_user_func('image'.$format, $image);

		return ob_get_clean();
	}
}
