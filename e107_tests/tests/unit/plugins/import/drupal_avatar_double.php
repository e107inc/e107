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
 * A Drupal site that answers with whatever the test says, without a network; declared once the provider is loaded.
 */
class drupal_avatar_double extends drupal_import
{
	/** @var array every URL the importer asked for through the guarded fetch */
	public $requested = array();

	public function fetchRemoteFile($url, $localName)
	{
		$this->requested[] = $url;

		return file_put_contents(e_TEMP.$localName, drupal_source_stream::$bytes) !== false;
	}
}

/**
 * The same Drupal site behind PHP's http:// stream wrapper, for a fetch that bypasses the guarded one.
 */
class drupal_source_stream
{
	/** @var string bytes every address answers with */
	public static $bytes = '';

	/** @var array every address opened through the wrapper */
	public static $opened = array();

	/** @var resource|null set by PHP */
	public $context;

	/** @var int */
	private $position = 0;

	public function stream_open($path, $mode, $options, &$opened_path)
	{
		self::$opened[] = $path;
		$this->position = 0;

		return true;
	}

	public function stream_read($count)
	{
		$chunk = (string) substr(self::$bytes, $this->position, $count);
		$this->position += strlen($chunk);

		return $chunk;
	}

	public function stream_eof()
	{
		return $this->position >= strlen(self::$bytes);
	}

	public function stream_stat()
	{
		return array('size' => strlen(self::$bytes));
	}

	public function url_stat($path, $flags)
	{
		return array('size' => strlen(self::$bytes));
	}
}

/**
 * An object somebody left in the source site's database, noting every way it is brought to life.
 */
class drupal_avatar_stored_object
{
	/** @var string[] */
	public static $used = array();

	public function __wakeup()
	{
		self::$used[] = __FUNCTION__;
	}

	public function __toString()
	{
		self::$used[] = __FUNCTION__;

		return 'files';
	}
}
