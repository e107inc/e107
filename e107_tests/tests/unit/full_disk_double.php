<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * Stream wrapper for a flat folder on a disk that can be full or refuse to read; opening a file for writing still empties it.
 */
class full_disk_double
{
	/** @var bool */
	public static $isFull = false;

	/** @var bool */
	public static $isUnreadable = false;

	/** @var string[] contents by address */
	public static $files = array();

	/** @var resource|null */
	public $context;

	/** @var string */
	private $address;

	/** @var int */
	private $position = 0;

	public function stream_open($address, $mode)
	{
		$this->address = $address;

		if($mode[0] === 'r')
		{
			return !self::$isUnreadable && isset(self::$files[$address]);
		}

		if($mode[0] === 'x' && isset(self::$files[$address]))
		{
			return false;
		}

		self::$files[$address] = '';

		return true;
	}

	public function stream_read($count)
	{
		$part = (string) substr(self::$files[$this->address], $this->position, $count);
		$this->position += strlen($part);

		return $part;
	}

	public function stream_write($data)
	{
		if(self::$isFull)
		{
			return 0;
		}

		self::$files[$this->address] .= $data;

		return strlen($data);
	}

	public function stream_flush()
	{
		return true;
	}

	public function stream_eof()
	{
		return $this->position >= strlen(self::$files[$this->address]);
	}

	public function stream_stat()
	{
		return $this->url_stat($this->address);
	}

	public function stream_metadata()
	{
		return true;
	}

	public function unlink($address)
	{
		unset(self::$files[$address]);
		clearstatcache();

		return true;
	}

	public function rename($from, $to)
	{
		self::$files[$to] = self::$files[$from];
		unset(self::$files[$from]);
		clearstatcache();

		return true;
	}

	public function url_stat($address)
	{
		if(isset(self::$files[$address]))
		{
			return array('mode' => 0100666, 'size' => strlen(self::$files[$address]));
		}

		return substr($address, -1) === '/' ? array('mode' => 0040777, 'size' => 0) : false;
	}
}
