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

	/**
	 * A blue JPEG whose pixels are stored with a red band along the top and a green one along the left, marked with an EXIF orientation as a phone marks a photo.
	 *
	 * @param int $orientation 1 to 8, as EXIF counts them
	 * @param int $width of the stored pixels
	 * @param int $height of the stored pixels
	 * @return string the bytes a file of it holds
	 */
	protected function phonePhoto($orientation, $width = 160, $height = 80)
	{
		$image = imagecreatetruecolor($width, $height);
		imagefilledrectangle($image, 0, 0, $width, $height, 0x0000FF);
		imagefilledrectangle($image, 0, 0, $width, 15, 0xFF0000);
		imagefilledrectangle($image, 0, 16, 15, $height, 0x00FF00);

		ob_start();
		imagejpeg($image, null, 100);
		$jpeg = ob_get_clean();

		$exif = "Exif\0\0MM\0*".pack('NnnnNnnN', 8, 1, 0x0112, 3, 1, $orientation, 0, 0);

		return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
	}

	/**
	 * @param string $bytes what a file of a {@see Images::phonePhoto()} holds, however it was turned or resized
	 * @return string its size and the sides its bands are on, such as '80x160 red right green top'
	 */
	protected function phonePhotoShows($bytes)
	{
		$image = imagecreatefromstring($bytes);
		$width = imagesx($image);
		$height = imagesy($image);
		$shows = $width.'x'.$height;

		$middles = array(
			'top'    => array($width >> 1, 2),
			'bottom' => array($width >> 1, $height - 3),
			'left'   => array(2, $height >> 1),
			'right'  => array($width - 3, $height >> 1),
		);

		foreach(array('red' => 16, 'green' => 8) as $colour => $bits)
		{
			foreach($middles as $side => $point)
			{
				if(((imagecolorat($image, $point[0], $point[1]) >> $bits) & 0xFF) > 0x7F)
				{
					$shows .= ' '.$colour.' '.$side;
				}
			}
		}

		return $shows;
	}
}
