<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * PHP's file wrapper, standing in until e107_config.php is opened, which it serves as the text {@see thumb_config_double::serve()} was given; PHP's own wrapper then takes over again.
 */
class thumb_config_double
{
	/** @var resource|null */
	public $context;

	/** @var string */
	private static $config = '';

	/** @var string */
	private $data = '';

	/** @var int */
	private $read = 0;

	/**
	 * @param string $config the text to serve in place of e107_config.php
	 * @return void
	 */
	public static function serve($config)
	{
		self::$config = $config;
		self::wrap();
	}

	/**
	 * @return void
	 */
	private static function wrap()
	{
		stream_wrapper_unregister('file');
		stream_wrapper_register('file', __CLASS__);
	}

	/**
	 * @param string $path
	 * @param string $mode
	 * @param int $options
	 * @param string|null $opened
	 * @return bool
	 */
	public function stream_open($path, $mode, $options, &$opened)
	{
		stream_wrapper_restore('file');

		if(basename($path) === 'e107_config.php')
		{
			$this->data = self::$config;
		}
		else
		{
			$this->data = (string) file_get_contents($path);
			self::wrap();
		}

		return true;
	}

	/**
	 * @param int $count
	 * @return string
	 */
	public function stream_read($count)
	{
		$chunk = (string) substr($this->data, $this->read, $count);
		$this->read += strlen($chunk);

		return $chunk;
	}

	/**
	 * @return bool
	 */
	public function stream_eof()
	{
		return $this->read >= strlen($this->data);
	}

	/**
	 * @return array
	 */
	public function stream_stat()
	{
		return array('size' => strlen($this->data));
	}

	/**
	 * @param int $option
	 * @param int $arg1
	 * @param int $arg2
	 * @return bool
	 */
	public function stream_set_option($option, $arg1, $arg2)
	{
		return false;
	}

	/**
	 * @param string $path
	 * @param int $flags
	 * @return array|false
	 */
	public function url_stat($path, $flags)
	{
		stream_wrapper_restore('file');
		$stat = @stat($path);
		self::wrap();

		return $stat;
	}
}
