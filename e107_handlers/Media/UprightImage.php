<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Media;

use Closure;
use Intervention\Image\Gd\Driver;
use Intervention\Image\Image;
use Intervention\Image\ImageManager;

/**
 * A picture resized as a browser shows its file, for code that saves it again without its EXIF data.
 *
 * It is turned after it is resized, which takes less memory than turning it first. Where PHP has no exif extension it stays as it is stored.
 *
 * @internal
 */
final class UprightImage
{
	/** @var array[] by EXIF orientation, the stored side that each side a viewer sees comes from */
	private static $storedSides = array(
		2 => array('top' => 'top', 'right' => 'left', 'bottom' => 'bottom', 'left' => 'right'),
		3 => array('top' => 'bottom', 'right' => 'left', 'bottom' => 'top', 'left' => 'right'),
		4 => array('top' => 'bottom', 'right' => 'right', 'bottom' => 'top', 'left' => 'left'),
		5 => array('top' => 'left', 'right' => 'bottom', 'bottom' => 'right', 'left' => 'top'),
		6 => array('top' => 'left', 'right' => 'top', 'bottom' => 'right', 'left' => 'bottom'),
		7 => array('top' => 'right', 'right' => 'top', 'bottom' => 'left', 'left' => 'bottom'),
		8 => array('top' => 'right', 'right' => 'bottom', 'bottom' => 'left', 'left' => 'top'),
	);

	/** @var int[] by EXIF orientation, the degrees to turn the stored picture by, counterclockwise */
	private static $angles = array(3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90);

	/** @var int[] the EXIF orientations to mirror after that */
	private static $mirrored = array(2, 4, 5, 7);

	/** @var Image */
	private $image;

	/** @var int as EXIF counts them from 1 to 8 */
	private $orientation;

	/**
	 * @param ImageManager $images
	 * @param string $path
	 */
	public function __construct(ImageManager $images, $path)
	{
		$this->image = $images->make($path);
		$exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
		$orientation = isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
		$this->orientation = isset(self::$storedSides[$orientation]) ? $orientation : 1;
	}

	/**
	 * @return Image at its full size
	 */
	public function turned()
	{
		if(isset(self::$angles[$this->orientation]))
		{
			$this->image->rotate(self::$angles[$this->orientation]);
		}

		if(in_array($this->orientation, self::$mirrored, true))
		{
			$this->mirror();
		}

		$this->orientation = 1;

		return $this->image;
	}

	/**
	 * @param int|null $width
	 * @param int|null $height
	 * @param Closure $constraints as {@see Image::resize()} takes them
	 * @return Image
	 */
	public function resize($width, $height, Closure $constraints)
	{
		list($width, $height) = $this->asStored($width, $height);
		$this->image->resize($width, $height, $constraints);

		return $this->turned();
	}

	/**
	 * @param int $width
	 * @param int|null $height the width where it is null
	 * @param string $position the side to keep: top, right, bottom, left or center
	 * @param Closure|null $constraints as {@see Image::fit()} takes them
	 * @return Image cropped to that size
	 */
	public function fit($width, $height, $position, $constraints = null)
	{
		if(isset(self::$storedSides[$this->orientation][$position]))
		{
			$position = self::$storedSides[$this->orientation][$position];
		}

		list($width, $height) = $this->asStored($width, $height === null ? $width : $height);
		$this->image->fit($width, $height, $constraints, $position);

		return $this->turned();
	}

	/**
	 * @param int|null $width
	 * @param int|null $height
	 * @return array the width and the height, swapped for a picture that is stored on its side
	 */
	private function asStored($width, $height)
	{
		return $this->orientation > 4 ? array($height, $width) : array($width, $height);
	}

	/**
	 * Mirrors the picture left to right; with GD not through {@see Image::flip()}, which draws a blank picture on PHP 8.6.
	 */
	private function mirror()
	{
		if($this->image->getDriver() instanceof Driver)
		{
			imageflip($this->image->getCore(), IMG_FLIP_HORIZONTAL);
		}
		else
		{
			$this->image->flip();
		}
	}
}
