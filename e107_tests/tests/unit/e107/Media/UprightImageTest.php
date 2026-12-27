<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Media;

use Intervention\Image\ImageManager;

/**
 * A picture is resized and cropped as a browser shows its file, whichever way its pixels are stored.
 */
class UprightImageTest extends \Codeception\Test\Unit
{
	use \Test\Images;
	use \Test\ScratchFiles;

	/** @var string */
	private $dir;

	protected function _before()
	{
		$this->dir = $this->makeScratchDir('upright');
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	/**
	 * @return array[] EXIF orientation, then the size and the sides a viewer sees the stored top (red) and the stored left (green) on, at full size and 40 pixels wide
	 */
	public function orientations()
	{
		return array(
			'as stored'                    => array(1, '160x80 red top green left', '40x20 red top green left'),
			'mirrored'                     => array(2, '160x80 red top green right', '40x20 red top green right'),
			'upside down'                  => array(3, '160x80 red bottom green right', '40x20 red bottom green right'),
			'upside down and mirrored'     => array(4, '160x80 red bottom green left', '40x20 red bottom green left'),
			'on its side and mirrored'     => array(5, '80x160 red left green top', '40x80 red left green top'),
			'on its side, turn right'      => array(6, '80x160 red right green top', '40x80 red right green top'),
			'on its side, other, mirrored' => array(7, '80x160 red right green bottom', '40x80 red right green bottom'),
			'on its side, turn left'       => array(8, '80x160 red left green bottom', '40x80 red left green bottom'),
			'a number EXIF does not have'  => array(9, '160x80 red top green left', '40x20 red top green left'),
		);
	}

	/**
	 * @dataProvider orientations
	 */
	public function testAPhotoIsTurnedAsItsOrientationSays($orientation, $shows)
	{
		self::assertSame($shows, $this->shows($this->picture($this->phonePhoto($orientation))->turned()));
	}

	/**
	 * @dataProvider orientations
	 */
	public function testAPhotoIsResizedToTheWidthAViewerSees($orientation, $full, $shows)
	{
		$resized = $this->picture($this->phonePhoto($orientation))->resize(40, null, function ($constraint)
		{
			$constraint->aspectRatio();
		});

		self::assertSame($shows, $this->shows($resized));
	}

	/**
	 * @dataProvider orientations
	 */
	public function testAPhotoIsCroppedToTheSideAViewerSees($orientation)
	{
		$photo = $this->phonePhoto($orientation);
		$expected = array();
		$cropped = array();

		foreach(array('top', 'right', 'bottom', 'left', 'center') as $side)
		{
			$expected[$side] = $this->shows($this->picture($photo)->turned()->fit(40, 30, null, $side));
			$cropped[$side] = $this->shows($this->picture($photo)->fit(40, 30, $side));
		}

		self::assertSame($expected, $cropped);
	}

	public function testACropWithoutAHeightIsASquare()
	{
		self::assertSame('40x40 red right green top', $this->shows($this->picture($this->phonePhoto(6))->fit(40, null, 'top')));
	}

	public function testAPhotoIsTurnedWhicheverLettersItsNameBeginsWith()
	{
		self::assertSame('80x160 red right green top', $this->shows($this->picture($this->phonePhoto(6), 'фото.jpg')->turned()));
	}

	/**
	 * @return array[] a format whose files here have no EXIF data
	 */
	public function plainFormats()
	{
		return array(array('jpeg'), array('png'), array('gif'));
	}

	/**
	 * @dataProvider plainFormats
	 */
	public function testAPictureWithoutAnOrientationStaysAsItIsStored($format)
	{
		$image = $this->picture($this->image($format, 20, 10), 'plain.'.$format)->turned();

		self::assertSame(array(20, 10), array($image->width(), $image->height()));
	}

	/**
	 * @param string $bytes what the file holds
	 * @param string $name
	 * @return UprightImage
	 */
	private function picture($bytes, $name = 'photo.jpg')
	{
		file_put_contents($this->dir.$name, $bytes);

		return new UprightImage(new ImageManager(), $this->dir.$name);
	}

	/**
	 * @param \Intervention\Image\Image $image
	 * @return string as {@see \Test\Images::phonePhotoShows()} tells it
	 */
	private function shows($image)
	{
		return $this->phonePhotoShows((string) $image->encode('jpg', 100));
	}
}
