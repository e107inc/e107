<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * The request that asks e107.org which release of e107 is the newest on a release channel.
 */
class UpdateCheck
{
	/** @var Gate */
	private $gate;

	/** @var string */
	private $channel;

	/**
	 * @param Gate $gate
	 * @param string $channel 'preview' asks for the preview channel's releases, anything else for the stable ones
	 */
	public function __construct(Gate $gate, $channel)
	{
		$this->gate = $gate;
		$this->channel = (string) $channel;
	}

	/**
	 * @return Answer as {@see Gate::request()} gives it; every call is a request of its own, and no earlier answer is read
	 */
	public function ask()
	{
		return $this->gate->request(Endpoints::UPDATE_CHECK, ($this->channel === 'preview') ? array('channel' => 'preview') : array());
	}
}
