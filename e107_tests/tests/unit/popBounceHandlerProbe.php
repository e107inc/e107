<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Records whether a bounce check reached the IMAP calls, so a test can fail without a mailbox.
 */
class pop3BounceHandlerOpenProbe extends pop3BounceHandler
{
	/** @var int */
	public $opened = 0;

	/** @var int */
	public $counted = 0;

	/** @var int */
	public $closed = 0;

	/** @var mixed what openMailbox() returns; false is a refused or failed open */
	public $openResult = false;

	/**
	 * @return string
	 */
	public function mailbox()
	{
		return $this->server;
	}

	/**
	 * @return bool
	 */
	public function willDelete()
	{
		return $this->delBounce;
	}

	/**
	 * @return mixed
	 */
	protected function openMailbox()
	{
		$this->opened++;

		return $this->openResult;
	}

	/**
	 * @return int
	 */
	function getTotalMails()
	{
		$this->counted++;

		return parent::getTotalMails();
	}

	/**
	 * The count the cron would see, without the call itself being recorded.
	 *
	 * @return int
	 */
	public function rawTotal()
	{
		return parent::getTotalMails();
	}

	/**
	 * @return void
	 */
	function close_mailbox()
	{
		$this->closed++;
		parent::close_mailbox();
	}

	/**
	 * @return void
	 */
	public function rawClose()
	{
		parent::close_mailbox();
	}
}

/**
 * Supplies the list imap_headers() would have returned, including its false failure.
 */
class pop3BounceHandlerHeaderProbe extends pop3BounceHandler
{
	/** @var array|false */
	public $headers;

	/**
	 * @param array|false $headers
	 */
	public function __construct($headers)
	{
		parent::__construct(array(
			'mail_bounce_user'  => 'bounce',
			'mail_bounce_pass'  => 'secret',
			'mail_bounce_pop3'  => 'mail.example.com',
			'mail_bounce_type'  => 'pop3',
		));
		$this->headers = $headers;
		// An object, as imap_open() returns on PHP 8; truthy, and not a resource.
		$this->mailResource = new stdClass();
	}

	/**
	 * @return array|false
	 */
	protected function mailboxHeaders()
	{
		return $this->headers;
	}
}
