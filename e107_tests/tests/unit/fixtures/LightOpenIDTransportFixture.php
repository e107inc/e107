<?php

/**
 * {@see \Hybridauth\Thirdparty\OpenID\LightOpenID} with its transport chosen by the test rather than by the host's curl and open_basedir settings, recording every request it makes.
 */
class LightOpenIDTransportFixture extends \Hybridauth\Thirdparty\OpenID\LightOpenID
{
	/** @var string|null request_curl or request_streams, or null to fetch nothing and fail every request */
	public $transport = 'request_curl';

	/** @var string[] each request made, as its method and address */
	public $requests = array();

	protected function request($url, $method = 'GET', $params = array(), $update_claimed_id = false)
	{
		$this->requests[] = $method . ' ' . $url;

		if($this->transport === null)
		{
			throw new \Hybridauth\Thirdparty\OpenID\ErrorException('This client fetches nothing.');
		}

		return $this->{$this->transport}($url, $method, $params, $update_claimed_id);
	}
}
