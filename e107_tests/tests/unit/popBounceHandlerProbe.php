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
			'mail_bounce_user'   => 'bounce',
			'mail_bounce_pass'   => 'secret',
			'mail_bounce_email'  => 'bounce@example.com',
			'mail_bounce_pop3'   => 'mail.example.com',
			'mail_bounce_type'   => 'pop3',
			'mail_bounce_delete' => 0,
		));
		$this->headers = $headers;
		// An object, as imap_open() returns on PHP 8.1; truthy, and not a resource.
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

/**
 * A failed open whose reason is the text imap_last_error() would have returned.
 */
class pop3BounceHandlerLastErrorProbe extends pop3BounceHandlerOpenProbe
{
	/** @var string */
	public $error = "Authentication failed\n";

	/**
	 * @return string
	 */
	protected function lastImapError()
	{
		return $this->error;
	}
}

/**
 * connect() matches master's void signature and still leaves a handle for processBounces().
 */
class pop3BounceHandlerVoidConnect extends pop3BounceHandler
{
	/** @var int */
	public $counted = 0;

	/** @var int */
	public $closed = 0;

	/**
	 * @return void
	 */
	function connect()
	{
		$this->mailResource = new stdClass();
	}

	/**
	 * @return int
	 */
	function getTotalMails()
	{
		$this->counted++;

		return 0;
	}

	/**
	 * @return void
	 */
	function close_mailbox()
	{
		$this->closed++;
	}
}

/**
 * A mailbox holding one bounced email with the given body.
 */
class pop3BounceHandlerMailProbe extends pop3BounceHandlerVoidConnect
{
	/** @var string */
	public $body = '';

	/** @var array the identifiers handed on to the mail manager */
	public $marked = array();

	/**
	 * @return void
	 */
	function connect()
	{
		parent::connect();
		$this->mailManager = $this;
	}

	/**
	 * @return int
	 */
	function getTotalMails()
	{
		return 1;
	}

	/**
	 * @param int $mid
	 * @return array
	 */
	function getHeaders($mid)
	{
		return array('bounce' => true);
	}

	/**
	 * @param int $mid
	 * @param string $mode
	 * @return string
	 */
	function getBody($mid, $mode = '')
	{
		return $this->body;
	}

	/**
	 * @param string $bounceString
	 * @param string $emailAddress
	 * @return void
	 */
	public function markBounce($bounceString, $emailAddress = '')
	{
		$this->marked[] = $bounceString;
	}
}
