<?php

define('WSDL_CACHE_NONE', 0);

/**
 * Stands in for ext/soap's SoapClient and its WSDL_CACHE_NONE in a test process without it, keeping the arguments each client is built with.
 */
class SoapClient
{
	/** @var array[] the WSDL and the options of each client built, in order */
	public static $built = array();

	/**
	 * @param string $wsdl
	 * @param array $options
	 */
	public function __construct($wsdl, $options = array())
	{
		self::$built[] = array($wsdl, $options);
	}
}
