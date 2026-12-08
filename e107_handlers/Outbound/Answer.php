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
 * What {@see Gate::request()} came back with.
 */
class Answer
{
	/** The reason of an answer the privacy tier refused before any request was made. */
	const REFUSED = 'tier';

	/** @var string */
	private $reason;

	/** @var string */
	private $body;

	/** @var string */
	private $detail;

	/**
	 * @param string $reason '' for a request that succeeded, otherwise why it did not
	 * @param mixed $body what the transport returned; kept when it is a string, whatever the reason
	 * @param string $detail what the transport said, kept only when the request failed
	 */
	public function __construct($reason = '', $body = '', $detail = '')
	{
		$this->reason = (string) $reason;
		$this->body = is_string($body) ? $body : '';
		$this->detail = ($this->reason === '') ? '' : (string) $detail;
	}

	/**
	 * @return bool
	 */
	public function succeeded()
	{
		return $this->reason === '';
	}

	/**
	 * @return bool true when the privacy tier said no, so no request was made
	 */
	public function refused()
	{
		return $this->reason === self::REFUSED;
	}

	/**
	 * @return string what the server sent, also with a status that makes the request a failure; '' when nothing came back or no request was made
	 */
	public function body()
	{
		return $this->body;
	}

	/**
	 * @return string '' on success, otherwise tier, dns, connect, timeout, tls, http-<status>, empty, unresolved (the host did not resolve, or the outbound address policy refused it) or failed
	 */
	public function reason()
	{
		return $this->reason;
	}

	/**
	 * @return string what the transport said about a failure, '' when it said nothing or the request succeeded
	 */
	public function detail()
	{
		return $this->detail;
	}
}
