<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2013 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * e107 Mailout - mail database API and utility routines
 *
 * $URL: https://e107.svn.sourceforge.net/svnroot/e107/trunk/e107_0.8/e107_handlers/redirection_class.php $
 * $Id: redirection_class.php 11922 2010-10-27 11:31:18Z secretr $
 * $Revision: 12125 $
*/

/**
 *
 * @package     e107
 * @subpackage    e107_handlers
 * @version    $Id: mail_manager_class.php 12125 2011-04-08 05:11:38Z e107coders $;
 *
 * @todo - consider whether to extract links in text-only emails
 * @todo - support separate template for the text part of emails
 *
 * This class isolates the caller from the underlying database used to buffer and send emails.
 * Also includes a number of useful routines
 *
 * This is the 'day to day' module - there's an admin class which extends this one.
 *
 * There are two parts to the database:
 * a) Email body (including attachments etc)
 * b) Target recipients - potentially including target-specific values to substitute
 *
 * There is an option to override the style information sent if the email is to include
 * theme-related information. Create file 'emailstyle.css' in the current theme directory, and this
 * will be included in preference to the current theme style.
 *
 *
 *
 * Event Triggers generated
 * ------------------------
 * mailbounce - when an email bounce is received
 * maildone - when the sending of a complete bulk email is complete (also does 'Notify' event)
 *
 *
 * Database tables
 * ---------------
 * mail_recipients            - Details of individual recipients (targets) of an email
 * mail_target_id        Unique ID for this target/email combination
 * mail_recipient_id    User ID (if registered user), else zero
 * mail_recipient_email Email address of recipient
 * mail_recipient_name    Name of recipient
 * mail_status            Status of this  entry - see define() statements below
 * mail_detail_id        Email body link
 * mail_send_date        Earliest date/time when email may be sent. Once mail sent, actual time/date of sending (or time of failure to send)
 * mail_target_info    Array of target-specific info for substitution into email. Key is the code in the email body, value is the substitution
 *
 * mail_content            - Details of the email to be sent to a number of people
 * mail_source_id
 * mail_content_status    Overall status of mailshot record - See define() statements below
 * mail_togo_count        Number of recipients to go
 * mail_sent_count        Number of successful sends (including bounces)
 * mail_fail_count        Number of unsuccessful sends
 * mail_bounce_count    Number of bounced emails
 * mail_start_send        Time/date of sending first email
 * mail_end_send        Time/date of sending last email
 * mail_create_date
 * mail_creator        User ID
 * mail_create_app        ID string for application/plugin creating mail
 * mail_e107_priority    Our internal priority - generally high for single emails, low for bulk emails
 * mail_notify_complete Notify options when email complete
 * mail_last_date        Don't send after this date/time
 * mail_title            A description of the mailout - not sent
 * mail_subject        Subject line
 * mail_body            Body text - the 'raw' text as entered/specified by the user
 * mail_body_templated    Complete body text after applying the template, but before any variable substitutions
 * mail_other            Evaluates to an array of misc info - cc, bcc, attachments etc
 *
 * mail_other constituents:
 * mail_sender_email    Sender's email address
 * mail_sender_name    Sender's name
 * mail_copy_to        Any recipients to copy
 * mail_bcopy_to        Any recipients to BCC
 * mail_attach            Comma-separated list of attachments
 * mail_send_style        Send style -  HTML, text, template name etc
 * mail_selectors        Details of the selection criteria used for recipients (Only used internally)
 * mail_include_images    TRUE if to embed images, FALSE to add link to them
 * mail_body_alt        If non-empty, use for alternate email text (generally the 'plain text' alternative)
 * mail_overrides        If non-empty, any overrides for the mailer, set by the template
 * mail_body_author    User ID of whoever wrote the body; it expands shortcodes only for an administrator
 * mail_body_parse     Expand the body's shortcodes whoever wrote it, as notify::send() always has
 * mail_site           Scheme and host of this site as the main administrator who saved the mail used it, '' if anybody else did
 *
 *
 *
 * Within internal arrays, a flat structure is adopted, with 'mail_other' merged with the rest of the 'mail_content' values.
 * Variables relating to DB values all begin 'mail_' - others are internal (volatile) control variables
 */

if (!defined('e107_INIT'))
{
	exit;
}

e107::includeLan(e_LANGUAGEDIR . e_LANGUAGE . '/admin/lan_mailout.php');        // May be needed by anything loading this class

define('MAIL_STATUS_SENT', 0);            // Mail sent. Email handler happy, but may have bounced (or may be yet to bounce)
define('MAIL_STATUS_BOUNCED', 1);
define('MAIL_STATUS_CANCELLED', 2);
define('MAIL_STATUS_PARTIAL', 3);        // A run which was abandoned - errors, out of time etc
define('MAIL_STATUS_FAILED', 5);        // Failure on initial send - rejected by selected email handler
// This must be the numerically highest 'processing complete' code
define('MAIL_STATUS_PENDING', 10);        // Mail which is in the sending list (even if outside valid sending window)
// This must be the numerically lowest 'not sent' code
// E107_EMAIL_MAX_TRIES values used in here for retry counting
define('MAIL_STATUS_MAX_ACTIVE', 19);    // Highest allowable 'not sent or processed' code
define('MAIL_STATUS_SAVED', 20);        // Identifies an email which is just saved (or in process of update)
define('MAIL_STATUS_HELD', 21);            // Held pending release
define('MAIL_STATUS_TEMP', 22);            // Tags entries which aren't yet in any list


/**
 *
 */
class e107MailManager
{

	const    E107_EMAIL_PRIORITY_LOW = 1;        // 'E107' priorities, to determine what to do next.
	const    E107_EMAIL_PRIORITY_MED = 3;        // Distinct from the priority which can be assigned to the...
	const    E107_EMAIL_PRIORITY_HIGH = 5;        // actual email when sending. Use LOW or MED for bulk mail, HIGH for individual emails.

	const    E107_EMAIL_MAX_TRIES = 3;            // Maximum number of tries by us (mail server may do more)
	// - max allowable value is MAIL_STATUS_MAX_ACTIVE - MAIL_STATUS_PENDING

	/** Days after which an email is too old to go out by itself once the queue has stood still {@see e107MailManager::holdOldEmails()} */
	const    OVERDUE_DAYS = 7;
	/** Days without a move after which the queue has stood still; long enough for a scheduled task that runs once a month */
	const    STANDSTILL_DAYS = 35;
	/** Row of the core table with the time at which the queue last moved */
	const    LAST_MOVE = 'mail_queue_last_move';

	private $debugMode = false;
	protected $e107;

	/** @var e_db_pdo */
	protected $db = null;                    // Use our own database object - this one for reading data

	/** @var e_db_pdo */
	protected $db2 = null;                // Use our own database object - this one for updates
	protected $queryActive = false;        // Keeps track of unused records in currently active query
	protected $mailCounters = array();    // Counters to track adding recipients
	protected $queryCount = array();        // Stores total number of records if SQL_CALC_ROWS is used (index = db object #)
	protected $currentBatchInfo = array();    // Used during batch send to hold info about current mailout
	protected $currentMailBody = '';            // Buffers current mail body
	protected $currentTextBody = '';            // Alternative text body (if required)

	const HTML_TAG = '~(<[a-zA-Z/](?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)~';

	/** @var string scheme and host that the activation address of the mail in hand begins with, or the site's own */
	private $siteAddress = '';

	/** @var string what {@see e107MailManager::logNamesShown()} noted last */
	private $lastNote = '';

	/**
	 * @var string[] the body that was read last, and what {@see e_parse::inOneReading()} made of it
	 */
	private $lastReading = array('', '');

	/** @var e107Email */
	protected $mailer = null;                // Mailer class when required
	protected $mailOverrides = false;        // Any overrides to be passed to the mailer


	// Array defines DB types to be used
	protected $dbTypes = array(
		'mail_recipients' => array
		(
			'mail_target_id'       => 'int',
			'mail_recipient_id'    => 'int',
			'mail_recipient_email' => 'todb',
			'mail_recipient_name'  => 'todb',
			'mail_status'          => 'int',
			'mail_detail_id'       => 'int',
			'mail_send_date'       => 'int',
			'mail_target_info'     => 'string'            // Don't want entities here!
		),
		'mail_content'    => array(
			'mail_source_id'       => 'int',
			'mail_content_status'  => 'int',
			'mail_total_count'     => 'int',
			'mail_togo_count'      => 'int',
			'mail_sent_count'      => 'int',
			'mail_fail_count'      => 'int',
			'mail_bounce_count'    => 'int',
			'mail_start_send'      => 'int',
			'mail_end_send'        => 'int',
			'mail_create_date'     => 'int',
			'mail_creator'         => 'int',
			'mail_create_app'      => 'todb',
			'mail_e107_priority'   => 'int',
			'mail_notify_complete' => 'int',
			'mail_last_date'       => 'int',
			'mail_title'           => 'todb',
			'mail_subject'         => 'todb',
			'mail_body'            => 'todb',
			'mail_body_templated'  => 'todb',
			'mail_other'           => 'string',        // Don't want entities here!
			'mail_media'           => 'string'
		)
	);

	// Array defines defaults for 'NOT NULL' fields where a default can't be set in the field definition
	protected $dbNull = array('mail_recipients' => array
	(
		'mail_target_info' => ''
	),
	                          'mail_content'    => array(
		                          'mail_body'           => '',
		                          'mail_body_templated' => '',
		                          'mail_other'          => ''
	                          )
	);

	// List of fields which are combined into the 'mail_other' field of the email
	protected $dbOther = array(
		'mail_sender_email'   => 1,
		'mail_sender_name'    => 1,
		'mail_copy_to'        => 1,
		'mail_bcopy_to'       => 1,
		'mail_attach'         => 1,
		'mail_send_style'     => 1,            // HTML, text, template name etc
		'mail_selectors'      => 1,            // Only used internally
		'mail_include_images' => 1,            // Used to determine whether to embed images, or link to them
		'mail_body_alt'       => 1,            // If non-empty, use for alternate email text (generally the 'plain text' alternative)
		'mail_overrides'      => 1,
		'mail_body_author'    => 1,            // User ID of whoever wrote the body; it expands shortcodes only for an administrator
		'mail_body_parse'     => 1             // Expand the body's shortcodes whoever wrote it, as notify::send() always has
	);

	// List of fields which are the status counts of an email, and their titles
	protected $mailCountFields = array(
		'mail_togo_count'   => LAN_MAILOUT_83,
		'mail_sent_count'   => LAN_MAILOUT_82,
		'mail_fail_count'   => LAN_MAILOUT_128,
		'mail_bounce_count' => LAN_MAILOUT_144,
	);

	/**
	 * Constructor
	 *
	 *
	 * @return void
	 */
	public function __construct($overrides = array())
	{

		$this->e107 = e107::getInstance();

		$pref = e107::pref('core');

		$bulkmailer = (!empty($pref['bulkmailer'])) ? $pref['bulkmailer'] : $pref['mailer'];

		//	if($overrides === false)
		//	{
		$overrides['mailer'] = $bulkmailer;
		//	}

		$this->mailOverrides = $overrides;

		if (deftrue('e_DEBUG_BULKMAIL'))
		{
			$this->debugMode = true;
		}

		if ($this->debugMode === true)
		{
			e107::getMessage()->addWarning('Debug Mode is active. Emailing will only be simulated!');
		}


	}


	/**
	 * Generate an array of data which can be passed directly to the DB routines.
	 * Only valid DB fields are copied
	 * Combining/splitting of fields is done as necessary
	 * (This is essentially the translation between internal storage format and db storage format. If
	 * the DB format changes, only this routine and its counterpart should need changing)
	 *
	 * @param $data - array of email-related data in internal format
	 * @param $addMissing - if TRUE, undefined fields are added
	 *
	 * @return array
	 */
	public function mailToDb(&$data, $addMissing = false)
	{

		$res = array();
		$res1 = array();
		// Generate the 'mail_other' array first
		foreach ($this->dbOther as $f => $v)
		{
			if (isset($data[$f]))
			{
				$res1[$f] = $data[$f];
			}
			elseif ($addMissing)
			{
				$res1[$f] = '';
			}
		}

		// Now do the main email array
		foreach ($this->dbTypes['mail_content'] as $f => $v)
		{
			if (isset($data[$f]))
			{
				$res[$f] = $data[$f];
			}
			elseif ($addMissing)
			{
				$res[$f] = '';
			}
		}

		$res['mail_other'] = e107::serialize($res1, false);    // Ready to write to DB

		if (!empty($res['mail_media']))
		{
			$res['mail_media'] = e107::serialize($res['mail_media']);
		}

		return $res;
	}


	/**
	 * Given an array (row) of data retrieved from the DB table, converts to internal format.
	 * Combining/splitting of fields is done as necessary
	 * (This is essentially the translation between internal storage format and db storage format. If
	 * the DB format changes, only this routine and its counterpart should need changing)
	 *
	 * @param $data - array of DB-sourced email-related data
	 * @param $addMissing - if TRUE, undefined fields are added
	 *
	 * @return array of data
	 */
	public function dbToMail(&$data, $addMissing = false)
	{

		$res = array();

		foreach ($this->dbTypes['mail_content'] as $f => $v)
		{
			if (isset($data[$f]))
			{
				$res[$f] = $data[$f];
			}
			elseif ($addMissing)
			{
				$res[$f] = '';
			}
		}
		if (isset($data['mail_other']))
		{

			$tmp = e107::unserialize($data['mail_other']);
			if (is_array($tmp))
			{
				$res = array_merge($res, $tmp);
			}
			else
			{
				$res['Array_ERROR'] = 'No array found';
			}
			unset($res['mail_other']);
		}
		if ($addMissing)
		{
			foreach ($this->dbOther as $f => $v)
			{
				$res[$f] = '';
			}
		}

		if (isset($data['mail_media']))
		{
			$res['mail_media'] = e107::unserialize($data['mail_media']);
		}

		return $res;
	}


	/**
	 * Generate an array of mail recipient data which can be passed directly to the DB routines.
	 * Only valid DB fields are copied
	 * Combining/splitting of fields is done as necessary
	 * (This is essentially the translation between internal storage format and db storage format. If
	 * the DB format changes, only this routine and its counterpart should need changing)
	 *
	 * @param $data - array of email target-related data in internal format
	 * @param $addMissing - if TRUE, undefined fields are added
	 *
	 * @return array
	 */
	public function targetToDb(&$data, $addMissing = false)
	{    // Direct correspondence at present (apart from needing to convert potential array $data['mail_target_info']) - but could change
		$res = array();
		foreach ($this->dbTypes['mail_recipients'] as $f => $v)
		{
			if (isset($data[$f]))
			{
				$res[$f] = $data[$f];
			}
			elseif ($addMissing)
			{
				$res[$f] = '';
			}
		}
		if (isset($data['mail_target_info']) && is_array($data['mail_target_info']))
		{
			$tmp = e107::serialize($data['mail_target_info'], true);
			$res['mail_target_info'] = $tmp;
		}

		return $res;
	}


	/**
	 * Given an array (row) of data retrieved from the DB table, converts to internal format.
	 * Combining/splitting of fields is done as necessary
	 * (This is essentially the translation between internal storage format and db storage format. If
	 * the DB format changes, only this routine and its counterpart should need changing)
	 *
	 * @param $data - array of DB-sourced target-related data
	 * @param $addMissing - if TRUE, undefined fields are added
	 *
	 * @return array
	 */
	public function dbToTarget(&$data, $addMissing = false)
	{    // Direct correspondence at present - but could change
		$res = array();
		foreach ($this->dbTypes['mail_recipients'] as $f => $v)
		{
			if (isset($data[$f]))
			{
				$res[$f] = $data[$f];
			}
			elseif ($addMissing)
			{
				$res[$f] = '';
			}
		}

		if (isset($data['mail_target_info']))
		{
			$tmp = e107::unserialize($data['mail_target_info']);
			$res['mail_target_info'] = $tmp;
		}

		return $res;
	}


	/**
	 * Given an array (row) of data retrieved from the DB table, converts to internal format.
	 * Combining/splitting of fields is done as necessary
	 * This version intended for 'Joined' reads which have both recipient and content data
	 *
	 * @param $data - array of DB-sourced target-related data
	 * @param $addMissing - if TRUE, undefined fields are added
	 *
	 * @return array
	 */
	public function dbToBoth(&$data, $addMissing = false)
	{

		$res = array();
		$oneToOne = array_merge($this->dbTypes['mail_content'], $this->dbTypes['mail_recipients']);        // List of valid elements


		// Start with simple 'one to one' fields
		foreach ($oneToOne as $f => $v)
		{
			if (isset($data[$f]))
			{
				$res[$f] = $data[$f];
			}
			elseif ($addMissing)
			{
				$res[$f] = '';
			}
		}

		// Now array fields
		if (isset($data['mail_other']))
		{
			$tmp = e107::unserialize($data['mail_other']);
			if (is_array($tmp))
			{
				$res = array_merge($res, $tmp);
			}
			unset($res['mail_other']);
		}
		elseif ($addMissing)
		{
			foreach ($this->dbOther as $f => $v)
			{
				$res[$f] = '';
			}
		}
		if (isset($data['mail_target_info']))
		{
			$clean = stripslashes($data['mail_target_info']);
			$tmp = e107::unserialize($clean);    // May have escaped data

			$res['mail_target_info'] = $tmp;
		}

		if (isset($data['mail_media']))
		{
			$res['mail_media'] = e107::unserialize($data['mail_media']);
		}

		return $res;
	}


	/**
	 * Set the internal debug/logging level
	 *
	 * @return void
	 */
	public function controlDebug($level = 0)
	{

		$this->debugMode = $level;
	}


	/**
	 *    Internal function to create a db object for our use if none exists
	 */
	protected function checkDB($which = 1)
	{

		if (($which == 1) && ($this->db == null))
		{
			$this->db = e107::getDb('mail1');
		}
		if (($which == 2) && ($this->db2 == null))
		{
			$this->db2 = e107::getDb('mail2');;
		}
	}


	/**
	 * Internal function to create a mailer object for our use if none exists
	 */
	protected function checkMailer()
	{

		if ($this->mailer != null)
		{
			return;
		}
		if (!class_exists('e107Email'))
		{
			require_once(e_HANDLER . 'mail.php');
		}
		$this->mailer = new e107Email($this->mailOverrides);
	}


	/**
	 *    Set the override values for the mailer object.
	 *
	 * @param array $overrides - see mail.php for details of accepted values
	 *
	 * @return boolean TRUE if accepted, FALSE if rejected
	 */
	public function setMailOverrides($overrides)
	{

		if ($this->mailer != null)
		{
			return false;
		}        // Mailer already created - it's too late!
		$this->mailOverrides = $overrides;
	}


	/**
	 * Convert numeric representation of mail status to a text string
	 *
	 * @param int $status - numeric value of status
	 * @return string text value
	 */
	public function statusToText($status)
	{

		switch (intval($status))
		{
			case MAIL_STATUS_SENT :
				return LAN_MAILOUT_211;
			case MAIL_STATUS_BOUNCED :
				return LAN_MAILOUT_213;
			case MAIL_STATUS_CANCELLED :
				return LAN_MAILOUT_218;
			case MAIL_STATUS_PARTIAL :
				return LAN_MAILOUT_219;
			case MAIL_STATUS_FAILED :
				return LAN_MAILOUT_212;
			case MAIL_STATUS_PENDING :
				return LAN_MAILOUT_214;
			case MAIL_STATUS_SAVED :
				return LAN_MAILOUT_215;
			case MAIL_STATUS_HELD :
				return LAN_MAILOUT_217;
			default :
				if (($status > defset('MAIL_STATUS_PENDING')) && ($status <= defset('MAIL_STATUS_ACTIVE')))
				{
					return LAN_MAILOUT_214;
				}
		}

		return LAN_MAILOUT_216 . ' (' . $status . ')';        // General coding error
	}


	/**
	 * Validate a developer-supplied SELECT field list fail-closed so it can be
	 * embedded in a query. Accepts '*' or a comma-separated list of column
	 * identifiers; falls back to '*' if any token is not a valid identifier.
	 *
	 * @param e_db   $db     Connection instance providing quoteIdentifier().
	 * @param string $fields
	 * @return string Validated/quoted field list, or '*'.
	 */
	protected function validateFieldList($db, $fields)
	{
		$fields = trim((string) $fields);
		if ($fields === '' || $fields === '*')
		{
			return '*';
		}

		$out = array();
		foreach (explode(',', $fields) as $field)
		{
			$quoted = $db->quoteIdentifier(trim($field));
			if ($quoted === false)
			{
				return '*';                    // Anything unexpected -> safe default
			}
			$out[] = $quoted;
		}

		return implode(', ', $out);
	}


	/**
	 * Run a bound UPDATE that sets a map of column => value rows, filtered by a
	 * single column = value predicate. Replaces the legacy array-form
	 * update('table', array('data' => ..., 'WHERE' => 'col = n')) shape.
	 *
	 * @param e_db  $db       Connection instance to run on.
	 * @param string $table   Logical table name (no '#', no prefix).
	 * @param array  $data    column => value pairs to set (every value bound).
	 * @param string $keyCol  Column for the equality WHERE predicate.
	 * @param mixed  $keyVal  Value for the WHERE predicate (bound).
	 * @return int|bool Affected row count on success, FALSE on error.
	 */
	protected function updateByKey($db, $table, array $data, $keyCol, $keyVal)
	{
		$qb = $db->createQueryBuilder()->update($table);
		foreach ($data as $column => $value)
		{
			$qb->set($column, $value);
		}

		return $qb->where($keyCol, $keyVal)->execute();
	}


	/**
	 * Select the next $count emails in the send queue
	 * $count gives the maximum number. '*' does 'select all'
	 * @return boolean|handle Returns FALSE on error.
	 *         Returns a 'handle' on success (actually the ID in the DB of the email)
	 */
	public function selectEmails($count = 1)
	{

		$params = array(
			'contentStatus' => MAIL_STATUS_PENDING,
			'statusMin'     => MAIL_STATUS_PENDING,
			'maxActive'     => MAIL_STATUS_MAX_ACTIVE,
			'sendDate'      => time(),
			'lastDate'      => time(),
		);
		$useLimit = false;
		if (is_numeric($count))
		{
			if ($count < 1)
			{
				$count = 1;
			}
			$params['limit'] = (int) $count;
			$useLimit = true;
		}
		$this->checkDB(1);            // Make sure DB object created
		if (!$this->holdOldEmails())
		{
			return false;
		}
//		echo $query.'<br />';
		// Boundary: kept on the sanctioned bound execute() - selectEmails() returns the row COUNT
		// while getNextEmail() streams rows via $this->db->fetch() across calls; the
		// builder's eager fetchAll() would drain the result set and break that model.
		if ($useLimit)
		{
			$result = $this->db->execute(
				"SELECT mt.*, ms.* FROM `#mail_recipients` AS mt
							LEFT JOIN `#mail_content` AS ms ON mt.`mail_detail_id` = ms.`mail_source_id`
							WHERE ms.`mail_content_status` = :contentStatus
							AND mt.`mail_status` >= :statusMin
							AND mt.`mail_status` <= :maxActive
							AND mt.`mail_send_date` <= :sendDate
							AND (ms.`mail_last_date` >= :lastDate OR ms.`mail_last_date`=0)
							ORDER BY ms.`mail_e107_priority` DESC, mt.mail_target_id ASC LIMIT :limit",
				$params);
		}
		else
		{
			$result = $this->db->execute(
				"SELECT mt.*, ms.* FROM `#mail_recipients` AS mt
							LEFT JOIN `#mail_content` AS ms ON mt.`mail_detail_id` = ms.`mail_source_id`
							WHERE ms.`mail_content_status` = :contentStatus
							AND mt.`mail_status` >= :statusMin
							AND mt.`mail_status` <= :maxActive
							AND mt.`mail_send_date` <= :sendDate
							AND (ms.`mail_last_date` >= :lastDate OR ms.`mail_last_date`=0)
							ORDER BY ms.`mail_e107_priority` DESC, mt.mail_target_id ASC",
				$params);
		}

		if ($result !== false)
		{
			$this->queryActive = $result;        // Note number of emails to go
		}

		if ($result === 0)
		{
			$this->checkDB(2);
			$this->noteMove();
		}

		return $result;
	}


	/**
	 * Hold the emails that became too old while the queue stood still, until an administrator decides {@see e107MailManager::releaseEmails()}.
	 * As long as the queue moves, an email may wait for its turn as long as it takes.
	 *
	 * @return bool false if the database can't tell
	 */
	private function holdOldEmails()
	{
		$found = $this->db->createQueryBuilder()->select('e107_value')->from('core')
			->where('e107_name', self::LAST_MOVE)
			->execute();
		if ($found === false)
		{
			return false;
		}

		$lastMove = $found ? $this->db->fetch() : array('e107_value' => 0);
		if (abs(time() - (int) $lastMove['e107_value']) <= self::STANDSTILL_DAYS * 86400)
		{
			return true;
		}

		$before = time() - self::OVERDUE_DAYS * 86400;

		return $this->db->createQueryBuilder()->update('mail_content')
			->set('mail_content_status', MAIL_STATUS_HELD)
			->where('mail_content_status', MAIL_STATUS_PENDING)
			->where('mail_create_date', '<', $before)
			->whereExists(function ($query) use ($before)
			{
				$this->waitingRecipients($query)->where('mt.mail_send_date', '<', $before);
			})
			->execute() !== false;
	}


	/**
	 * Remember that the queue moves {@see e107MailManager::holdOldEmails()}.
	 */
	private function noteMove()
	{
		$this->db2->createQueryBuilder()->replace('core')
			->values(array('e107_name' => self::LAST_MOVE, 'e107_value' => time()))
			->execute();
	}


	/**
	 * @param \e107\Database\QueryBuilder $query becomes the query for the recipients that an email in mail_content still has to go to
	 * @return \e107\Database\QueryBuilder
	 */
	private function waitingRecipients($query)
	{
		return $query->select('mt.mail_target_id')
			->from('mail_recipients', 'mt')
			->whereColumn('mt.mail_detail_id', 'mail_source_id')
			->whereBetween('mt.mail_status', MAIL_STATUS_PENDING, MAIL_STATUS_MAX_ACTIVE);
	}


	/**
	 * The emails that the queue holds because they are too old; one that an administrator put on hold isn't among them.
	 *
	 * @return int[] their mail_source_id
	 */
	public function getOverdueEmails()
	{
		$this->checkDB(1);

		return array_map('intval', $this->db->createQueryBuilder()->select('mail_source_id')->from('mail_content')
			->where('mail_content_status', MAIL_STATUS_HELD)
			->whereExists(function ($query)
			{
				$this->waitingRecipients($query);
			})
			->fetchColumn());
	}


	/**
	 * Put emails that the queue holds back into it, for the people who haven't had them yet.
	 *
	 * @param int[] $handles others than {@see e107MailManager::getOverdueEmails()} returns are left as they are
	 * @return int|bool how many, or false on an error
	 */
	public function releaseEmails($handles)
	{
		$handles = array_intersect(array_map('intval', (array) $handles), $this->getOverdueEmails());

		return $handles ? $this->db->createQueryBuilder()->update('mail_content')
			->set('mail_content_status', MAIL_STATUS_PENDING)
			->set('mail_create_date', time())
			->whereIn('mail_source_id', $handles)
			->execute() : 0;
	}


	/**
	 * Get next email from selection (usually from selectEmails() )
	 * @return bool|array Returns array of email data if available - FALSE if no further data, no active query, or other error
	 */
	public function getNextEmail()
	{

		if (!$this->queryActive)
		{
			return false;
		}
		if ($result = $this->db->fetch())
		{
			$this->queryActive--;

			return $this->dbToBoth($result);
		}
		else
		{
			$this->queryActive = false;        // Make sure no further attempts to read emails

			return false;
		}
	}


	/**
	 * Call to see whether any emails left to try in current selection
	 * @return bool Returns number left unread in query - FALSE if no active query
	 */
	public function emailsToGo()
	{

		return $this->queryActive;            // Just return saved number
	}


	/**
	 * Call to send next email from selection
	 *
	 * @return bool|null Returns TRUE if successful, FALSE on fail (or no more to go)
	 *
	 * @todo Could maybe save parsed page in cache if more than one email to go
	 */
	public function sendNextEmail()
	{

		$counterList = array('mail_source_id', 'mail_togo_count', 'mail_sent_count', 'mail_fail_count', 'mail_start_send');

		if (($email = $this->getNextEmail()) === false)
		{
			return false;
		}

		$isGone = $this->isGone($email);
		if ($isGone === null)
		{
			return false;
		}


		/**
		 *    The $email variable has all the email data in 'flat' form, including that of the current recipient.
		 *    field $email['mail_target_info'] has variable substitution information relating to the current recipient
		 */
		if (count($this->currentBatchInfo))
		{
			//print_a($this->currentBatchInfo);
			if ($this->currentBatchInfo['mail_source_id'] != $email['mail_source_id'])
			{    // New email body etc started
				//echo "New email body: {$this->currentBatchInfo['mail_source_id']} != {$email['mail_source_id']}<br />";
				$this->currentBatchInfo = array();        // New source email - clear stored info
				$this->currentMailBody = '';            // ...and clear cache for message body
				$this->currentTextBody = '';
			}
		}
		if (count($this->currentBatchInfo) == 0)
		{
			//echo "First email of batch: {$email['mail_source_id']}<br />";
			foreach ($counterList as $k)
			{
				$this->currentBatchInfo[$k] = $email[$k];        // This copies across all the counts
			}
		}

		if (($this->currentBatchInfo['mail_sent_count'] > 0) || ($this->currentBatchInfo['mail_fail_count'] > 0))
		{    // Only send these on first email - otherwise someone could get inundated!
			unset($email['mail_copy_to']);
			unset($email['mail_bcopy_to']);
		}

		$targetData = array();        // Arrays for updated data

		$this->checkMailer();        // Make sure we have a mailer object to play with

		if ($this->currentBatchInfo['mail_start_send'] == 0)
		{
			$this->currentBatchInfo['mail_start_send'] = time();            // Log when we started processing this email
		}

		if (!$this->currentMailBody)
		{
			if (!empty($email['mail_body_templated']))
			{
				$this->currentMailBody = $email['mail_body_templated'];
			}
			else
			{
				$this->currentMailBody = $email['mail_body'];
			}

			$this->currentTextBody = varset($email['mail_body_alt'], null);
		}


		$mailToSend = $this->makeEmailBlock($email);            // Substitute mail-specific variables, attachments etc


		if ($this->debugMode)
		{

			echo "<h3>Preview</h3>";
			$preview = $this->mailer->preview($mailToSend);
			echo $preview;
			echo "<h3>Preview (HTML)</h3>";
			print_a($preview);
			$logName = "mailout_simulation_" . $email['mail_source_id'];
			e107::getLog()->addDebug("Sending Email to <" . $email['mail_recipient_name'] . "> " . $email['mail_recipient_email'])->toFile($logName, 'Mailout Simulation Log', true);
			$result = true;


			$this->mailer->setDebug(true);
			echo "<h2>SendEmail()->Body</h2>";
			print_a($this->mailer->Body);
			echo "<h2>SendEmail()->AltBody</h2>";
			print_a($this->mailer->AltBody);
			echo "<h1>_________________________________________________________________________</h1>";

			return null;


		}


		$result = $isGone ? false : $this->mailer->sendEmail($email['mail_recipient_email'], $email['mail_recipient_name'], $mailToSend, true);


		if ($this->debugMode)
		{
			return true;
		}

		// Try and send


//		return;			// ************************************************** Temporarily stop DB being updated when line active *****************************

		$addons = $this->selectorAddons($email); // trigger e_mailout.php addons. 'sent' method.

		foreach ($addons as $plug)
		{
			if ($plug === 'core')
			{
				continue;
			}

			if ($cls = e107::getAddon($plug, 'e_mailout'))
			{
				$email['status'] = $result;

				if (e107::callMethod($cls, 'sent', $email) === false)
				{
					e107::getLog()->add($plug . ' sent process failed', $email, E_LOG_FATAL, 'SENT');
				}
			}
		}
		// --------------------------


		$this->checkDB(2);            // Make sure DB object created

		// Now update email status in DB. We just create new arrays of changed data
		if ($result === true)
		{    // Success!
			$targetData['mail_status'] = MAIL_STATUS_SENT;
			$targetData['mail_send_date'] = time();
			$this->currentBatchInfo['mail_togo_count']--;
			$this->currentBatchInfo['mail_sent_count']++;
		}
		elseif ($isGone)
		{
			$targetData['mail_status'] = MAIL_STATUS_CANCELLED;
			$this->currentBatchInfo['mail_togo_count']--;
		}
		else
		{    // Failure
			// If fail and still retries, downgrade priority
			if ($targetData['mail_status'] > MAIL_STATUS_PENDING)
			{
				$targetData['mail_status'] = max($targetData['mail_status'] - 1, MAIL_STATUS_PENDING);        // One off retry count
				$targetData['mail_e107_priority'] = max($email['mail_e107_priority'] - 1, 1);    // Downgrade priority to avoid clag-ups
			}
			else
			{
				$targetData['mail_status'] = MAIL_STATUS_FAILED;
				$this->currentBatchInfo['mail_togo_count'] = max($this->currentBatchInfo['mail_togo_count'] - 1, 0);
				$this->currentBatchInfo['mail_fail_count']++;
				$targetData['mail_send_date'] = time();
			}
		}

		if (isset($this->currentBatchInfo['mail_togo_count']) && ($this->currentBatchInfo['mail_togo_count'] == 0))
		{
			$this->currentBatchInfo['mail_end_send'] = time();
			$this->currentBatchInfo['mail_content_status'] = MAIL_STATUS_SENT;
		}

		// Update DB record, mail record with status (if changed). Must use different sql object
		if (count($targetData))
		{
			//print_a($targetData);
			$this->db2->createQueryBuilder()->update('mail_recipients')
				->valuesTyped($targetData, $this->dbTypes['mail_recipients'])
				->where('mail_target_id', (int) $email['mail_target_id'])
				->execute();
			$this->noteMove();
		}

		if (count($this->currentBatchInfo))
		{
			//print_a($this->currentBatchInfo);
			$this->db2->createQueryBuilder()->update('mail_content')
				->valuesTyped($this->currentBatchInfo, $this->dbTypes['mail_content'])
				->where('mail_source_id', (int) $email['mail_source_id'])
				->execute();
		}

		if (($this->currentBatchInfo['mail_togo_count'] == 0) && ($email['mail_notify_complete'] > 0)) // Need to notify completion
		{
			$email = array_merge($email, $this->currentBatchInfo);        // This should ensure the counters are up to date
			$mailInfo = LAN_MAILOUT_247 . '<br />' . LAN_TITLE . ': ' . $email['mail_title'] . '<br />' . LAN_MAILOUT_248 . ' ' . $this->statusToText($email['mail_content_status']) . '<br />';
			$mailInfo .= '<br />' . LAN_MAILOUT_249 . '<br />';
			foreach ($this->mailCountFields as $f => $t)
			{
				$mailInfo .= $t . ' => ' . $email[$f] . '<br />';
			}
			$mailInfo .= LAN_MAILOUT_250;
			$message = array(                // Use same structure for email and notify
				'mail_subject' => LAN_MAILOUT_244 . ' ' . $email['mail_subject'],
				'mail_body'    => $mailInfo . '<br />'
			);

			if ($email['mail_notify_complete'] & 1) // Notify email initiator
			{
				$row = $this->db2->createQueryBuilder()
					->select('user_name', 'user_email')->from('user')
					->where('user_id', (int) $email['mail_creator'])
					->fetchRow();
				if ($row)
				{
					e107::getEmail()->sendEmail($row['user_name'], $row['user_email'], $message, false);
				}
			}
			if ($email['mail_notify_complete'] & 2) // Do e107 notify
			{
				require_once(e_HANDLER . "notify_class.php");
				//	notify_maildone($message); // FIXME
			}
			e107::getEvent()->trigger('maildone', $email);
		}

		return $result;
	}


	/**
	 *    Given an email block, creates an array of data compatible with PHPMailer, including any necessary substitutions
	 *
	 * $eml['subject']
	 * $eml['sender_email']    - 'From' email address
	 * $eml['sender_name']        - 'From' name
	 * $eml['replyto']            - Optional 'reply to' field
	 * $eml['replytonames']    - Name(s) corresponding to 'reply to' field  - only used if 'replyto' used
	 * $eml['send_html']        - if TRUE, includes HTML part in messages (only those added after this flag)
	 * $eml['add_html_header'] - if TRUE, adds the 2-line DOCTYPE declaration to the front of the HTML part (but doesn't add <head>...</head>)
	 * $eml['body']            - message body. May be HTML or text. Added according to the current state of the HTML enable flag
	 * $eml['attach']            - string if one file, array of filenames if one or more.
	 * $eml['copy_to']            - comma-separated list of cc addresses.
	 * $eml['cc_names']        - comma-separated list of cc names. Optional, used only if $eml['copy_to'] specified
	 * $eml['bcopy_to']        - comma-separated list
	 * $eml['bcc_names']        - comma-separated list of bcc names. Optional, used only if $eml['copy_to'] specified
	 * $eml['bouncepath']        - Sender field (used for bounces)
	 * $eml['returnreceipt']    - email address for notification of receipt (reading)
	 * $eml['inline_images']    - array of files for inline images
	 * $eml['priority']        - Email priority (1 = High, 3 = Normal, 5 = low)
	 * $eml['e107_header']        - Adds specific 'X-e107-id:' header
	 * $eml['extra_header']    - additional headers (format is name: value
	 * $eml['wordwrap']        - Set wordwrap value
	 * $eml['split']            - If true, sends an individual email to each recipient
	 * $eml['template']        - template to use. 'default'
	 * $eml['shortcodes']        - array of shortcode values. eg. array('MY_SHORTCODE'=>'12345');
	 */
	/**
	 * @param array $email
	 * @return array
	 */
	protected function makeEmailBlock($email)
	{
		return $this->filledInBlock($this->withSignInValuesOnThisSiteOnly($email));
	}


	/**
	 * @param array $email as {@see e107MailManager::makeEmailBlock()} takes it
	 * @return array what that returns, with every value wherever its name stands
	 */
	private function filledInBlock($email)
	{
		$mailSubsInfo = array(
			'subject'      => 'mail_subject',
			'sender_email' => 'mail_sender_email',
			'sender_name'  => 'mail_sender_name',
			// 'email_replyto'		- Optional 'reply to' field 
			// 'email_replytonames'	- Name(s) corresponding to 'reply to' field  - only used if 'replyto' used
			'copy_to'      => 'mail_copy_to',        // - comma-separated list of cc addresses.
			//'email_cc_names' - comma-separated list of cc names. Optional, used only if $eml['email_copy_to'] specified
			'bcopy_to'     => 'mail_bcopy_to',
			// 'email_bcc_names' - comma-separated list of bcc names. Optional, used only if $eml['email_copy_to'] specified
			//'bouncepath'		- Sender field (used for bounces)
			//'returnreceipt'	- email address for notification of receipt (reading)
			//'email_inline_images'	- array of files for inline images
			//'priority'		- Email priority (1 = High, 3 = Normal, 5 = low)
			//'extra_header'	- additional headers (format is name: value
			//'wordwrap'		- Set wordwrap value
			//'split'			- If true, sends an individual email to each recipient
			'template'     => 'mail_send_style', // required
			'shortcodes'   => 'mail_target_info', // required
			'e107_header'  => 'mail_recipient_id'

		);


		$result = array();


		if (!isset($email['mail_source_id']))
		{
			$email['mail_source_id'] = 0;
		}
		if (!isset($email['mail_target_id']))
		{
			$email['mail_target_id'] = 0;
		}
		if (!isset($email['mail_recipient_id']))
		{
			$email['mail_recipient_id'] = 0;
		}


		foreach ($mailSubsInfo as $k => $v)
		{
			if (isset($email[$v]))
			{
				$result[$k] = $email[$v];
				//unset($email[$v]);
			}
		}


		// Do any substitutions
		$search = array();
		$replace = array();
		$values = varset($email['mail_target_info'], array());
		foreach ($values as $k => $v)
		{
			$search[] = '|' . $k . '|';
			$replace[] = $v;
		}

		$tp = e107::getParser();

		$body = $this->bodyInOneReading();
		$template = e107::getCoreTemplate('email', varset($email['mail_send_style']), 'front', true);
		$this->checkMailer();
		$bodyValues = $this->mailer->placeholdersForBody($values, empty($template['html']) ? varset($email['mail_overrides'], array()) : $template);

		$text = $this->currentTextBody;

		if (!empty($email['mail_apart']))
		{
			$body = $this->withBlanksBesideNames($body, $email['mail_apart'], true);
			$text = $this->withBlanksBesideNames($text, $email['mail_apart'], false);
			$result['subject'] = $this->withBlanksBesideNames(varset($result['subject'], ''), $email['mail_apart'], false);
		}

		if ($template && (!empty($email['mail_body_parse']) || $tp->shortcodeModifiersForAuthor('BODY', varset($email['mail_body_author'], 0)) === 'BODY'))
		{
			$body = $this->parseShortcodes($body, $bodyValues);
		}

		$result['email_body'] = str_replace($search, $bodyValues, $body);

		if ($text)
		{
			$result['mail_body_alt'] = str_replace($search, $replace, $text);
		}

		$result['send_html'] = ($email['mail_send_style'] != 'textonly');
		$result['add_html_header'] = false;                // We look after our own headers


		// Set up any extra mailer parameters that need it
		if (!vartrue($email['e107_header']))
		{
			$result['e107_header'] = intval($email['mail_recipient_id']) . '/' . intval($email['mail_source_id']) . '/' . intval($email['mail_target_id']);
		}

		if (isset($email['mail_attach']) && (trim($email['mail_attach']) || is_array($email['mail_attach'])))
		{
			$tp = e107::getParser();

			if (is_array($email['mail_attach']))
			{
				foreach ($email['mail_attach'] as $k => $v)
				{
					$result['email_attach'][$k] = $tp->replaceConstants($v);
				}
			}
			elseif(is_string($email['mail_attach']))
			{
				$attach = trim($email['mail_attach']);
				$result['email_attach'] = $tp->replaceConstants($attach);
			}
		}

		if (isset($email['mail_overrides']) && is_array($email['mail_overrides']))
		{
			$result = array_merge($result, $email['mail_overrides']);
		}

		//	$title = "<h4>".__METHOD__." Line: ".__LINE__."</h4>";
		//	e107::getAdminLog()->addDebug($title.print_a($email,true),true);

		if (!empty($email['mail_media']))
		{
			$result['media'] = $email['mail_media'];
		}

		//	$title2 = "<h4>".__METHOD__." Line: ".__LINE__."</h4>";
		//	e107::getAdminLog()->addDebug($title2.print_a($result,true),true);

		$result['shortcodes']['MAILREF'] = $email['mail_source_id'];

		if ($this->debugMode)
		{
			echo "<h3>makeEmailBlock() : Incoming</h3>";
			print_a($email);

			echo "<h3>makeEmailBlock(): Outgoing</h3>";
			print_a($result);
		}

		return $result;
	}


	/**
	 * $email with the name of a key, password or sign-in name in place of its value, if the finished mail would show that value inside an address of another site.
	 *
	 * @param array $email as {@see e107MailManager::makeEmailBlock()} takes it
	 * @return array
	 */
	private function withSignInValuesOnThisSiteOnly($email)
	{
		$values = varset($email['mail_target_info']);

		if (!is_array($values))
		{
			return $email;
		}

		$marks = array();
		$own = isset($values['ACTIVATION_URL']) ? $values['ACTIVATION_URL'] : (isset($values['ACTIVATION_LINK']) ? $values['ACTIVATION_LINK'] : '');
		$noted = empty($email['mail_site']) ? (getperms('0') ? SITEURLBASE : '') : $email['mail_site'];
		$this->siteAddress = preg_match('~^(?:<a\s[^>]*?href=["\'])?\Khttps?://[^\s/?#@\\\\]++(?=/)~', $own, $found) ? $found[0] : (parse_url((string) e107::getPref('siteurl'), PHP_URL_HOST) ? '' : $noted);

		foreach (array('PASSWORD', 'LOGINNAME', 'SIGNUP_LINK', 'ACTIVATION_URL', 'ACTIVATION_LINK') as $name)
		{
			if (!empty($values[$name]))
			{
				$marks[$name] = 'x' . md5(uniqid(mt_rand(), true));
				$address = $this->siteAddress . '/' . $marks[$name];
				$shown = array('ACTIVATION_URL' => $address, 'ACTIVATION_LINK' => '<a href="' . $address . '">' . $address . '</a>');
				$values[$name] = isset($shown[$name]) ? $shown[$name] : $marks[$name];
			}
		}

		$block = $this->filledInBlock(array('mail_target_info' => $values) + $email);
		$typed = varset($block['subject']) . $block['email_body'] . varset($block['mail_body_alt']);

		foreach ($marks as $name => $mark)
		{
			if (strpos($typed, $mark) === false && strpos($typed, $name) === false)
			{
				$values[$name] = $email['mail_target_info'][$name];
				unset($marks[$name]);
			}
		}

		if (empty($marks))
		{
			return $email;
		}

		$this->checkMailer();
		$names = array_keys($marks);

		$email['mail_apart'] = array();

		do
		{
			$isFinal = true;
			$finished = new e107Email($this->mailOverrides);
			$finished->arraySet($this->filledInBlock(array('mail_target_info' => $values) + $email));

			$isHtml = $finished->ContentType !== 'text/plain';
			$withComments = $isHtml ? preg_replace('~<!--(?:\[[^\]>]*+\]>)?+|<!\[[^\]>]*+\](?:--)?+>|--!?>~', '', $finished->Body) : '';

			foreach ($marks as $name => $mark)
			{
				$inATag = ($name !== 'PASSWORD' && $name !== 'LOGINNAME');

				if (!$this->staysOnThisSite($finished->secureHeader($finished->Subject), $mark, false, $inATag)
					|| !$this->staysOnThisSite($finished->AltBody, $mark, false, $inATag)
					|| !$this->staysOnThisSite($finished->Body, $mark, $isHtml, $inATag)
					|| !$this->staysOnThisSite($withComments, $mark, $isHtml, $inATag))
				{
					$isFinal = false;
					$email['mail_apart'][$name] = isset($email['mail_apart'][$name]) ? $email['mail_apart'][$name] + 1 : 1;

					if ($email['mail_apart'][$name] > 3)
					{
						$values[$name] = $email['mail_target_info'][$name] = '{' . $name . '}';
						unset($marks[$name], $email['mail_apart'][$name]);
					}
				}
			}
		}
		while ($marks && !$isFinal);

		$noted = array_diff($names, array_keys($marks));

		foreach ($marks as $name => $mark)
		{
			if (isset($email['mail_apart'][$name]) && $email['mail_apart'][$name] > 1 && preg_match('~https?://\S*+\s++' . $mark . '~i', $finished->Body . "\n" . $finished->AltBody))
			{
				$noted[] = $name;
			}
		}

		$this->logNamesShown(varset($email['mail_source_id'], 0), $noted);

		return $email;
	}


	/**
	 * Writes one line to the admin log for a mail that shows names in place of sign-in data, or cuts the data off from an address, not one for each recipient.
	 *
	 * @param int      $id    of the mail, 0 for one that isn't saved
	 * @param string[] $names
	 * @return void
	 */
	private function logNamesShown($id, $names)
	{
		$note = 'ID: ' . (int) $id . ' ' . implode(', ', $names);

		if (empty($names) || $note === $this->lastNote)
		{
			return;
		}

		$this->lastNote = $note;

		if (!$id || !e107::getDb('mail_note')->createQueryBuilder()->from('admin_log')
				->where('dblog_eventcode', 'MAIL_07')->where('dblog_remarks', $note)->count())
		{
			e107::getLog()->add('MAIL_07', $note, E_LOG_WARNING);
		}
	}


	/**
	 * @param string $text   a finished part of a mail
	 * @param string $mark   letters and digits that stand in for a value
	 * @param bool   $isHtml
	 * @param bool   $inATag whether a link or picture of this site may hold the value
	 * @return bool false if $mark stands beside other text, or in an address that isn't this site's own, or if that can't be told
	 */
	private function staysOnThisSite($text, $mark, $isHtml, $inATag)
	{
		$text = $isHtml ? preg_replace('~[\r\n]|&\#(?:0*+1[03]|x0*+[ad]);~i', ' ', $text) : $text;
		$pieces = $isHtml ? preg_split(self::HTML_TAG, $text, -1, PREG_SPLIT_DELIM_CAPTURE) : array($text);
		$unread = 'scr[iI]pt|style|textarea|select|opt[iI]on|datal[iI]st';

		if (!$pieces || ($isHtml && preg_match('~<base[\s/>]|hyperl[iI]nkbase~i', $text) !== 0) || ($isHtml && preg_match('~<(' . $unread . ')(?=[\s/>])(?:(?!</\1(?=[\s/>])|' . $mark . ').)*+' . $mark . '~is', $text) !== 0))
		{
			return false;
		}

		if ($isHtml)
		{
			$shown = '';

			foreach ($pieces as $index => $piece)
			{
				$shown .= ($index % 2 === 0) ? $piece : (preg_match('~^<(?:br\s*+/?+|/tr\s*+)>$~iD', $piece) ? "\n" : '');
			}

			$shown = preg_replace('~<!--(?:(?!-->).)*+-->~s', '', $shown);

			if (!$this->standsApart($shown, $mark, true))
			{
				return false;
			}
		}

		foreach ($pieces as $index => $piece)
		{
			if (!(($index % 2 === 1) ? $this->tagStaysOnThisSite($piece, $mark, $inATag) : $this->standsApart($piece, $mark, $isHtml)))
			{
				return false;
			}
		}

		return true;
	}


	/**
	 * @param string $tag
	 * @param string $mark
	 * @param bool   $mayHold false for a value that belongs in no tag
	 * @return bool whether $mark stands in $tag only where its link or picture is an address of this site
	 */
	private function tagStaysOnThisSite($tag, $mark, $mayHold)
	{
		$count = substr_count(html_entity_decode($tag, ENT_QUOTES, 'UTF-8'), $mark);

		if (!$count || !$mayHold || preg_match('~\sp[iI]ng(?=[\s=/>])~i', $tag))
		{
			return !$count;
		}

		$attribute = '([^\s"\'<>/=]++)(?:\s*+=\s*+(?|"([^"]*+)"|\'([^\']*+)\'))?+';
		$held = 0;

		if (!preg_match('~^<[a-zA-Z][^\s"\'<>/=]*+(?:\s++' . str_replace('([^\s', '(?:[^\s', $attribute) . ')*+\s*+/?>$~D', $tag))
		{
			return false;
		}

		preg_match_all('~\s' . $attribute . '~', $tag, $attributes, PREG_SET_ORDER);

		foreach ($attributes as $found)
		{
			$address = html_entity_decode(varset($found[2], ''), ENT_QUOTES, 'UTF-8');
			$held += (in_array(eShims::strtolower($found[1]), array('href', 'src'), true) && ($address === $mark || $this->isAddressOfThisSite($address))) ? substr_count($address, $mark) : 0;
		}

		return $held === $count;
	}


	/**
	 * @param string $text what stands between two tags, or a text without any
	 * @param string $mark
	 * @param bool   $isHtml
	 * @return bool whether $mark stands by itself wherever $text holds it, or in a whole address of this site
	 */
	private function standsApart($text, $mark, $isHtml)
	{
		if ($isHtml)
		{
			if (preg_match('~<[a-zA-Z/]~', (string) substr($text, 0, strrpos($text, $mark))))
			{
				return false;
			}

			$signs = array(
				'~&(?:(?:lt(?!(?:cc|cir|dot|hree|imes|larr|quest|rPar|ri[ef]?);)|LT|\#0*+60(?!\d)|\#[xX]0*+3[cC](?![0-9a-fA-F]));?+|nvlt;)~',
				'~&(?:(?:gt(?!(?:cc|cir|dot|lPar|quest|r(?:approx|arr|dot|eqq?less|less|sim));)|GT|\#0*+62(?!\d)|\#[xX]0*+3[eE](?![0-9a-fA-F]));?+|nvgt;)~',
				'~&(?:quot|QUOT|\#0*+34(?!\d)|\#[xX]0*+22(?![0-9a-fA-F]));?+~',
			);

			return $this->standsApart(html_entity_decode($text, ENT_QUOTES, 'UTF-8'), $mark, false)
				&& $this->standsApart(html_entity_decode(preg_replace($signs, array('<', '>', '"'), $text), ENT_QUOTES, 'UTF-8'), $mark, false);
		}

		$beside = array('~^[(\[{<"\'*_\x{AB}\x{BB}\x{201C}-\x{201F}\x{2018}\x{201A}\x{A1}\x{BF}\x{3008}-\x{3011}]++~u', '~[)\]}>"\'*_.,;:!?\x{AB}\x{BB}\x{201C}-\x{201F}\x{2018}\x{2019}\x{2026}\x{3001}\x{3002}\x{3008}-\x{3011}\x{FF01}\x{FF09}\x{FF0C}\x{FF1A}\x{FF1B}\x{FF1F}]++$~uD');
		$words = preg_split('~([\t\n\r ]++)~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
		$rest = '';

		foreach ($words ?: array($mark . 'x') as $word)
		{
			if (strpos($word, $mark) === false)
			{
				$rest .= $word;
				continue;
			}

			$bare = preg_replace($beside, '', $word);

			if ($bare !== $mark && !$this->isNothingButAnAddressOfThisSite($bare))
			{
				return false;
			}

			$rest .= str_replace($bare, $mark, $word);
		}

		return $this->isInNoBracketedAddress($rest, $mark);
	}


	/**
	 * @param string $word
	 * @return bool whether $word is one address of this site, with no sign that could end it or begin another one
	 */
	private function isNothingButAnAddressOfThisSite($word)
	{
		return $this->isAddressOfThisSite($word) && !preg_match('~[^\x21-\x7E]|[`{}|\[\]()<>"^\'@,;]|www\.|(?!^)(?:https?|ftp|ma[iI]lto):~i', $word);
	}


	/**
	 * Some mail programs read an address across its blanks between < and >, or between two quotation marks in one line.
	 *
	 * @param string $text
	 * @param string $mark
	 * @return bool whether $mark stands outside of such a pair everywhere, or among nothing but words and addresses of this site
	 */
	private function isInNoBracketedAddress($text, $mark)
	{
		$quotes = '"\x{AB}\x{BB}\x{201C}-\x{201F}';

		if (preg_match_all('~<([^<>]*+)(?=>)|[' . $quotes . ']([^<>\r\n' . $quotes . ']*+)(?=[' . $quotes . '])~u', $text, $pairs, PREG_SET_ORDER) === false)
		{
			return false;
		}

		foreach ($pairs as $pair)
		{
			$part = end($pair);

			if (strpos($part, $mark) === false)
			{
				continue;
			}

			$before = preg_replace_callback('~https?://[^\s/?#]++/\S*+~i', function ($found)
			{
				return $this->isNothingButAnAddressOfThisSite(rtrim($found[0], ')].,;:!?')) ? ' ' : $found[0];
			}, str_replace($mark, ' ', (string) substr($part, 0, strrpos($part, $mark))));

			if (!preg_match('~^(?:[\p{L}\p{M}\p{N}\s,;!?\'()\x{2019}\x{3001}\x{FF0C}-]|[.:\x{3002}\x{FF1A}](?=\s))*+$~uD', $before)
				|| preg_match('~https?|ftp|ma[iI]lto|www|[.\x{3002}]\s*+$~iuD', $before)
				|| preg_match('~' . $mark . '(?:[^@]*+@|\s*+[.:%\x{3002}\x{FF0E}\x{FF61}]\S)~u', $part))
			{
				return false;
			}
		}

		return true;
	}


	/**
	 * $text with a blank on both sides of the names in $apart, so that no value becomes a part of what stands beside it.
	 *
	 * @param string $text   as it was typed, before any name is filled in
	 * @param int[]  $apart  name => 1 for blanks around the word that holds it, 2 for blanks around the name itself, 3 for a line of its own
	 * @param bool   $isHtml
	 * @return string
	 */
	private function withBlanksBesideNames($text, $apart, $isHtml)
	{
		$pieces = $isHtml ? preg_split(self::HTML_TAG, $text, -1, PREG_SPLIT_DELIM_CAPTURE) : array($text);
		$break = ($isHtml && e107::getParser()->isHtml($text)) ? '<br />' : " \n ";

		foreach ($pieces ?: array() as $index => $piece)
		{
			foreach (($index % 2 === 0) ? $apart : array() as $name => $around)
			{
				if (strpos($piece, $name) === false)
				{
					continue;
				}

				if ($around > 1)
				{
					$typed = '(?:\{' . $name . '(?:[:=][^{}]*+)?+\}|\|' . $name . '\|)';
					$piece = ($around > 2)
						? preg_replace('~\s*+(' . $typed . ')\s*+~', $break . '$1' . $break, $piece)
						: preg_replace(array('~(?<!\s)(?=' . $typed . ')~', '~' . $typed . '(?!\s)~'), array(' ', '$0 '), $piece);
					continue;
				}

				$words = preg_split('~(\s++|&nbsp;|&\#160;|\xC2\xA0|\xE3\x80\x80)~', $piece, -1, PREG_SPLIT_DELIM_CAPTURE);

				foreach ($words as $at => $word)
				{
					if (strpos($word, $name) !== false)
					{
						$words[$at] = (($at && trim($words[$at - 1]) === '') ? '' : ' ') . preg_replace('~(?!^)(?=https?://)~i', ' ', $word) . ' ';
					}
				}

				$piece = implode('', $words);
			}

			$pieces[$index] = $piece;
		}

		return $pieces ? implode('', $pieces) : $text;
	}




	/**
	 * @return string the body of the mail in hand as {@see e_parse::inOneReading()} returns it
	 */
	private function bodyInOneReading()
	{
		if ($this->lastReading[0] !== $this->currentMailBody)
		{
			$this->lastReading = array($this->currentMailBody, e107::getParser()->inOneReading($this->currentMailBody, true, true));
		}

		return $this->lastReading[1];
	}


	/**
	 * @param string $address
	 * @return bool whether $address is a full address of this site, in any of its languages, with no white space and no second address in it
	 */
	private function isAddressOfThisSite($address)
	{
		if (!preg_match('~^(https?://([^\s/?#@\\\\:]++)(?::(\d++))?+)(?:(?=[/?#])(?:(?!//)[^\s\\\\])*+)?$~D', $address, $found))
		{
			return false;
		}

		$ports = array('', '80', '443', (string) parse_url(SITEURL, PHP_URL_PORT));
		$domains = e107::getPref('multilanguage_domain');

		return ($this->siteAddress !== '' && $found[1] === $this->siteAddress) || (in_array(varset($found[3], ''), $ports, true)
			&& (e107::getInstance()->isTrustedHost($found[2]) || (is_array($domains) && in_array(eShims::strtolower($found[2]), array_map('trim', $domains), true))));
	}


	/**
	 * $html with its shortcodes filled in, each within one text, one attribute's value, or the inside of one comment or element whose content is not read as HTML. Braces that reach further stay as typed, and so does an inside that would end elsewhere once it is filled in.
	 *
	 * @param string $html
	 * @param array  $values placeholder => value, as {@see e107Email::placeholdersForBody()} returns them
	 * @param bool   $isInside whether $html is such an inside
	 * @return string
	 */
	private function parseShortcodes($html, $values, $isInside = false)
	{
		$names = str_replace('i', '[iI]', e_parse::ELEMENTS_NOT_READ_AS_HTML);
		$between = '[^<>"\'&]++|&(?!quot;|\#0?39;)|';
		$rawQuotes = '(?:' . $between . '"[^"]*+"|\'[^\']*+\')*+>';
		$storedQuotes = '(?:' . $between . '&quot;(?:[^"\'&]++|&(?!quot;))*+&quot;|&\#0?39;(?:[^"\'&]++|&(?!\#0?39;))*+&\#0?39;)*+>';
		$tag = '(?:' . $rawQuotes . '|' . $storedQuotes . ')';
		$blocks = '(?<start><!--(?!-?>))(?<inside>(?:[^-]++|-(?!-!?>))*+)|(?<element><(?<name>' . $names . ')(?=[\s/>])' . $tag . ')(?<content>(?:[^<]++|<(?!/\k<name>[\s/>]))*+)|';
		$pieces = '(?<tag></?[a-zA-Z]' . $tag . ')|(?<unreadable></?[a-zA-Z](?=[^<]*?(?:[>"\']|&quot;|&\#0?39;))[^<]*+)|[^<]++|<';

		$filled = preg_replace_callback('~' . ($isInside ? '' : $blocks) . $pieces . '~is', function ($piece) use ($values, $names)
		{
			if (strpos($piece[0], '{') === false || !empty($piece['unreadable']))
			{
				return $piece[0];
			}

			if (!empty($piece['tag']))
			{
				return $this->parseShortcodesInTag($piece['tag'], $values);
			}

			if (empty($piece['start']) && empty($piece['element']))
			{
				return e107::getParser()->parseTemplate($piece[0], true, $values);
			}

			$start = !empty($piece['start']) ? $piece['start'] : $this->parseShortcodesInTag($piece['element'], $values);
			$typed = !empty($piece['start']) ? $piece['inside'] : $piece['content'];
			$parsed = $this->parseShortcodes($typed, $values, true);
			$ends = '~<!--(?:-?!?>)?|--!?>' . (!empty($piece['start']) ? '' : '|</?(?:' . $names . ')(?=[\s/>])') . '~i';
			preg_match_all($ends, '<!--' . $typed . '-->', $endsTyped);
			preg_match_all($ends, '<!--' . $parsed . '-->', $endsParsed);

			return $start . (($endsTyped[0] === $endsParsed[0]) ? $parsed : $typed);
		}, $html);

		return ($filled === null) ? $html : $filled;
	}


	/**
	 * $tag with its shortcodes filled in. In a quoted value, a quotation mark that would end it is written as a character reference that no reading of the mail decodes.
	 *
	 * @param string $tag
	 * @param array  $values
	 * @return string
	 */
	private function parseShortcodesInTag($tag, $values)
	{
		$quoted = '(?<quote>["\'])(?:[^"\']++|(?!\k<quote>)["\'])*+\k<quote>|(?<stored>&quot;)(?:[^&]++|&(?!quot;))*+&quot;|(?<single>&\#0?39;)(?:[^&]++|&(?!\#0?39;))*+&\#0?39;';

		$filled = preg_replace_callback('~' . $quoted . '|(?:(?!&quot;|&\#0?39;)[^\s"\'])++~s', function ($part) use ($values)
		{
			if (strpos($part[0], '{') === false)
			{
				return $part[0];
			}

			$quote = !empty($part['quote']) ? $part['quote'] : (!empty($part['stored']) ? '&quot;' : (!empty($part['single']) ? $part['single'] : ''));
			$end = ($quote === '') ? '' : (string) substr($part[0], strrpos($part[0], $quote[0]));
			$typed = (string) substr($part[0], strlen($quote), strlen($part[0]) - strlen($quote) - strlen($end));
			$filled = e107::getParser()->parseTemplate($typed, true, $values);
			$ends = array('' => array(), '"' => array('"' => '&#x22;'), "'" => array("'" => '&#x27;'), '&quot;' => array('"' => '&#x22;', "'" => '&#x27;', '&quot;' => '&#x22;'));
			$single = array('"' => '&#x22;', "'" => '&#x27;', '&#039;' => '&#x27;', '&#39;' => '&#x27;');

			return $quote . strtr($filled, isset($ends[$quote]) ? $ends[$quote] : $single) . $end;
		}, $tag);

		return ($filled === null) ? $tag : $filled;
	}


	/**
	 * Whether the member an email was queued for has been banned or deleted since, and no other account has the address.
	 *
	 * @param array $email as {@see e107MailManager::dbToBoth()} returns it
	 * @return bool|null null if the database can't tell
	 */
	private function isGone($email)
	{
		if (empty($email['mail_recipient_id']))
		{
			return false;
		}

		require_once(e_HANDLER . 'user_handler.php');
		$this->checkDB(2);

		foreach (array('user_id' => (int) $email['mail_recipient_id'], 'user_email' => $email['mail_recipient_email']) as $column => $value)
		{
			$open = $this->db2->createQueryBuilder()->select('user_id')->from('user')
				->where($column, $value)
				->whereNotIn('user_ban', array(USER_BANNED, USER_BOUNCED_RESET, USER_TEMPORARY_ACCOUNT))
				->limit(1)
				->execute();

			if ($open !== 0)
			{
				return $open === false ? null : false;
			}
		}

		return true;
	}


	/**
	 * The mail addons that were on when an email was written on the Mail page: none for any other email.
	 *
	 * @param array $email as {@see e107MailManager::dbToBoth()} returns it
	 * @return array plugin folders, and 'core'
	 */
	private function selectorAddons($email)
	{
		return isset($email['mail_selectors']) && is_array($email['mail_selectors']) ? array_keys($email['mail_selectors']) : array();
	}


	/**
	 * Call to do a number of 'units' of email processing - from a cron job, for example
	 * Each 'unit' sends one email from the queue - potentially it could do some other task.
	 * @param $limit - number of units of work to do - zero to clear the queue (or do maximum allowed by a hard-coded limit)
	 * @param $pauseCount - pause after so many emails
	 * @param $pauseTime - time in seconds to pause after 'pauseCount' number of emails.
	 * @return void
	 */
	public function doEmailTask($limit = 0, $pauseCount = null, $pauseTime = 1)
	{

		if ($count = $this->selectEmails($limit))
		{
			$c = 1;
			while ($count > 0)
			{
				$this->sendNextEmail();
				$count--;

				if (!empty($pauseCount) && ($c === $pauseCount))
				{
					sleep($pauseTime);
					$c = 1;
				}

			}
			if ($this->mailer)
			{
				$this->mailer->allSent();        // Tidy up on completion
			}
		}
		//else
		//{

		// e107::getAdminLog()->addDebug("Couldn't select emails", true);
		//}
	}


	/**
	 * Saves an email to the DB
	 * @param $emailData
	 * @param $isNew - TRUE if a new email, FALSE if editing
	 *
	 *
	 * @return mail ID for success, FALSE on error
	 */
	public function saveEmail($emailData, $isNew = false)
	{

		$this->checkDB(2);                        // Make sure we have a DB object to use

		$dbData = $this->mailToDb($emailData, false);        // Convert array formats
		//	print_a($dbData);


		if ($isNew === true)
		{
			unset($dbData['mail_source_id']);                // Just in case - there are circumstances where might be set
			// Fill NOT NULL fields lacking a default, replicating the legacy array insert
			foreach ($this->dbNull['mail_content'] as $f => $v)
			{
				if (!isset($dbData[$f]))
				{
					$dbData[$f] = $v;
				}
			}
			$inserted = $this->db2->createQueryBuilder()->insert('mail_content')
				->valuesTyped($dbData, $this->dbTypes['mail_content'])
				->execute();
			$result = ($inserted !== false) ? $this->db2->lastInsertId() : false;
		}
		else
		{
			if (isset($dbData['mail_source_id']))
			{
				$result = $this->db2->createQueryBuilder()->update('mail_content')
					->valuesTyped($dbData, $this->dbTypes['mail_content'])
					->where('mail_source_id', (int) $dbData['mail_source_id'])
					->execute();
				if ($result !== false)
				{
					$result = $dbData['mail_source_id'];
				}
			}
			else
			{
				echo "Programming bungle! No mail_source_id in function saveEmail()<br />";
				$result = false;
			}
		}

		return $result;
	}


	/**
	 * Retrieve an email from the DB
	 * @param $mailID - number for email (assumed to be integral)
	 * @param $addMissing - if TRUE, any unset fields are added
	 *
	 * @return bool|array FALSE on error. Array of data on success.
	 */
	public function retrieveEmail($mailID, $addMissing = false)
	{

		if (!is_numeric($mailID) || ($mailID == 0))
		{
			return false;
		}
		$this->checkDB(2);                        // Make sure we have a DB object to use
		$qb = $this->db2->createQueryBuilder()
			->select('*')->from('mail_content')
			->where('mail_source_id', (int) $mailID);
		if ($qb->execute() === false)
		{
			return false;
		}
		$mailData = $this->db2->fetch();

		return $this->dbToMail($mailData, $addMissing);                // Convert to 'flat array' format
	}


	/**
	 * Delete an email from the DB, including (potential) recipients
	 * @param $mailID - number for email (assumed to be integral)
	 * @param $actions - allows selection of which DB to delete from
	 *
	 * @return bool|array FALSE on code error. Array of results on success.
	 */
	public function deleteEmail($mailID, $actions = 'all')
	{

		$result = array();
		if ($actions == 'all')
		{
			$actions = 'content,recipients';
		}
		$actArray = explode(',', $actions);

		if (!is_numeric($mailID) || ($mailID == 0))
		{
			return false;
		}

		$this->checkDB(2);                        // Make sure we have a DB object to use

		if (isset($actArray['content']))
		{
			$result['content'] = $this->db2->createQueryBuilder()->delete('mail_content')->where('mail_source_id', (int) $mailID)->execute();
		}
		if (isset($actArray['recipients']))
		{
			$result['recipients'] = $this->db2->createQueryBuilder()->delete('mail_recipients')->where('mail_detail_id', (int) $mailID)->execute();
		}

		return $result;
	}


	/**
	 * Initialise a set of counters prior to adding
	 * @param $handle - as returned by makeEmail()
	 * @return void
	 */
	public function mailInitCounters($handle)
	{

		$this->mailCounters[$handle] = array('add' => 0, 'dups' => 0, 'dberr' => 0);
	}


	/**
	 * Add a recipient to the DB, provide that email not already on the list.
	 * @param $handle - as returned by makeEmail()
	 * @param $mailRecip is an array of relevant info
	 * @param $priority - 'E107' priority for email (different to the priority included in the email)
	 * @return false|string|void - FALSE if error
	 *                 'dup' if duplicate of existing email
	 *                 integer - number of email recipient in DB
	 */
	public function mailAddNoDup($handle, $mailRecip, $initStatus = MAIL_STATUS_TEMP, $priority = self::E107_EMAIL_PRIORITY_LOW)
	{

		if (($handle <= 0) || !is_numeric($handle))
		{
			return false;
		}
		if (!isset($this->mailCounters[$handle]))
		{
			return 'nocounter';
		}

		$this->checkDB(1);            // Make sure DB object created

		if (empty($mailRecip['mail_recipient_email']))
		{
			e107::getMessage()->addError("Empty Recipient Email");

			return false;
		}


		$result = $this->db->createQueryBuilder()->select('mail_target_id')->from('mail_recipients')->where('mail_detail_id', (int) $handle)->where('mail_recipient_email', $mailRecip['mail_recipient_email'])->execute();


		if ($result === false)
		{
			return false;
		}
		elseif ($result != 0)
		{
			$this->mailCounters[$handle]['dups']++;

			return 'dup';
		}
		$mailRecip['mail_status'] = $initStatus;
		$mailRecip['mail_detail_id'] = $handle;
		$mailRecip['mail_send_date'] = time();

		$data = $this->targetToDb($mailRecip);
		// Convert internal types
		$inserted = $this->db->createQueryBuilder()->insert('mail_recipients')
			->valuesTyped($data, $this->dbTypes['mail_recipients'])
			->execute();
		if ($inserted !== false)
		{
			$this->mailCounters[$handle]['add']++;
		}
		else
		{
			$this->mailCounters[$handle]['dberr']++;

			return false;
		}
	}


	/**
	 * Update the mail record with the number of recipients as per counters
	 * @param $handle - as returned by makeEmail()
	 * @return mixed - FALSE if error
	 *                    - number set into counter if success
	 */
	public function mailUpdateCounters($handle)
	{

		if (($handle <= 0) || !is_numeric($handle))
		{
			return false;
		}
		if (!isset($this->mailCounters[$handle]))
		{
			return 'nocounter';
		}
		$this->checkDB(2);            // Make sure DB object created


		$updated = $this->db2->createQueryBuilder()->update('mail_content')
			->set('mail_togo_count', (int) $this->mailCounters[$handle]['add'])
			->where('mail_source_id', (int) $handle)
			->execute();
		if ($updated)
		{
			return $this->mailCounters[$handle]['add'];
		}

		return false;
	}


	/**
	 * @param $id
	 * @param $type
	 * @param $count
	 * @return false|mixed
	 */
	public function updateCounter($id, $type, $count)
	{

		if (empty($id) || empty($type))
		{
			return false;
		}

		// $type composes a column name; validate fail-closed against the schema.
		$column = 'mail_' . $type . '_count';
		if (!isset($this->dbTypes['mail_content'][$column]))
		{
			return false;
		}

		$updated = e107::getDb('mail')->createQueryBuilder()->update('mail_content')
			->set($column, (int) $count)
			->where('mail_source_id', (int) $id)
			->execute();

		return $updated ? $count : false;
	}


	/**
	 * Retrieve the counters for a mail record
	 * @param $handle - as returned by makeEmail()
	 * @return boolean - FALSE if error
	 *                    - array of counters if success
	 */
	public function mailRetrieveCounters($handle)
	{

		if (isset($this->mailCounters[$handle]))
		{
			return $this->mailCounters[$handle];
		}

		return false;
	}


	/**
	 * Update status for email, including all recipient entries (called once all recipients added)
	 * @param int $handle - as returned by makeEmail()
	 * @param $hold boolean - TRUE to set status to held, false to release for sending
	 * @param $notify - value to set in the mail_notify_complete field:
	 *            0 - no action on run complete
	 *            1 - notify admin who sent email only
	 *            2 - notify through e107 notify system only
	 *            3 - notify both
	 * @param $firstTime int - only valid if $hold === FALSE - earliest time/date when email may be sent
	 * @param $lastTime int - only valid if $hold === FALSE - latest time/date when email may be sent
	 * @return boolean TRUE on no errors, FALSE on errors
	 */
	public function activateEmail($handle, $hold = false, $notify = 0, $firstTime = 0, $lastTime = 0)
	{

		if (($handle <= 0) || !is_numeric($handle))
		{
			return false;
		}
		$this->checkDB(1);            // Make sure DB object created
		$setFirstTime = false;
		$setEndSend = false;
		if (!$hold)
		{        // Sending email - set sensible first and last times
			if ($lastTime < (time() + 3600))                // Force at least an hour to send emails
			{
				if ($firstTime < time())
				{
					$lastTime = time() + 86400;            // Standard delay - 24 hours
				}
				else
				{
					$lastTime = $firstTime + 86400;
				}
			}
			if ($firstTime > 0)
			{
				$setFirstTime = true;
			}
			$setEndSend = true;
		}

		// Set status of email body first
		$contentQb = $this->db->createQueryBuilder()->update('mail_content');
		if (!$hold)
		{
			// Update when we send - might be someone different
			$contentQb->set('mail_creator', USERID)->set('mail_create_date', time());
		}
		$contentQb->set('mail_notify_complete', (int) $notify)
			->set('mail_content_status', $hold ? MAIL_STATUS_HELD : MAIL_STATUS_PENDING);
		if ($setEndSend)
		{
			$contentQb->set('mail_end_send', $lastTime);
		}
		$contentQb->where('mail_source_id', (int) $handle);

		if (!$contentQb->execute())
		{
			e107::getLog()->addEvent(10, -1, 'MAIL', 'Activate/hold mail', 'mail_content: ' . $contentQb->getSQL() . '[!br!]Fail: ' . $this->db->getLastErrorText(), false, LOG_TO_ROLLING);

			return false;
		}

		// Now set status of individual emails
		$recipQb = $this->db->createQueryBuilder()->update('mail_recipients')
			->set('mail_status', $hold ? MAIL_STATUS_HELD : (MAIL_STATUS_PENDING + e107MailManager::E107_EMAIL_MAX_TRIES));
		if ($setFirstTime)
		{
			$recipQb->set('mail_send_date', $firstTime);
		}
		$recipQb->where('mail_detail_id', (int) $handle);

		if (false === $recipQb->execute())
		{
			e107::getLog()->addEvent(10, -1, 'MAIL', 'Activate/hold mail', 'mail_recipient: ' . $recipQb->getSQL() . '[!br!]Fail: ' . $this->db->getLastErrorText(), false, LOG_TO_ROLLING);

			return false;
		}

		return true;
	}


	/**
	 * Cancel sending of an email, including marking all unsent recipient entries
	 * $handle - as returned by makeEmail()
	 * @return boolean - TRUE on success, FALSE on failure
	 */
	public function cancelEmail($handle)
	{

		if (($handle <= 0) || !is_numeric($handle))
		{
			return false;
		}
		$this->checkDB(1);            // Make sure DB object created
		// Set status of individual emails first, so we can get a count
		$count = $this->db->createQueryBuilder()->update('mail_recipients')
			->set('mail_status', MAIL_STATUS_CANCELLED)
			->where('mail_detail_id', (int) $handle)
			->where('mail_status', '>', MAIL_STATUS_FAILED)
			->execute();
		if (false === $count)
		{
			return false;
		}
		// Now do status of email body - no emails to go, add those not sent to fail count
		$contentQb = $this->db->createQueryBuilder()->update('mail_content');
		$updated = $contentQb
			->set('mail_content_status', MAIL_STATUS_PARTIAL)
			->set('mail_togo_count', 0)
			->setExpression('mail_fail_count', $contentQb->raw('`mail_fail_count` + ' . $contentQb->createNamedParameter((int) $count)))
			->where('mail_source_id', (int) $handle)
			->execute();
		if (!$updated)
		{
			return false;
		}

		return true;
	}


	/**
	 * Put email on hold, including marking all unsent recipient entries
	 * @param int $handle - as returned by makeEmail()
	 * @return boolean - TRUE on success, FALSE on failure
	 */
	public function holdEmail($handle)
	{

		if (($handle <= 0) || !is_numeric($handle))
		{
			return false;
		}
		$this->checkDB(1);            // Make sure DB object created
		// Set status of individual emails first, so we can get a count
		$count = $this->db->createQueryBuilder()->update('mail_recipients')
			->set('mail_status', MAIL_STATUS_HELD)
			->where('mail_detail_id', (int) $handle)
			->where('mail_status', '>', MAIL_STATUS_FAILED)
			->execute();
		if (false === $count)
		{
			return false;
		}
		if ($count == 0)
		{
			return true;
		}        // If zero count, must have held email just as queue being emptied, so don't touch main status

		$updated = $this->db->createQueryBuilder()->update('mail_content')
			->set('mail_content_status', MAIL_STATUS_HELD)
			->where('mail_source_id', (int) $handle)
			->execute();
		if (!$updated)
		{
			return false;
		}

		return true;
	}


	/**
	 * Handle a bounce report.
	 * @param string $bounceString - the string from header X-e107-id
	 * @param string $emailAddress - optional email address string for checks
	 * @return bool|array| - TRUE on success, FALSE on failure
	 */
	public function markBounce($bounceString, $emailAddress = '')
	{

		$bounceString = trim($bounceString);

		$bounceInfo = array('mail_bounce_string' => $bounceString, 'mail_recipient_email' => $emailAddress);        // Ready for event data
		$errors = array();                        // Log all errors, at least until proven
		$this->checkMailer();
		$id = $this->mailer->readBounceIdentifier($bounceString);
		$vals = explode('/', (string) $id);        // Should get one or three fields

		if ($this->debugMode)
		{
			echo "<h4>Bounce String</h4>";
			print_a($bounceString);
			echo "<h4>Vals</h4>";
			print_a($vals);
		}

		if ($id === false)
		{
			$errors[] = 'Bad signature';
		}

		if (!is_numeric($vals[0]))                // Email recipient user id number (may be zero)
		{
			$errors[] = 'Bad user ID: ' . $vals[0];
		}

		$uid = intval($vals[0]);                // User ID (zero is valid)

		if (empty($errors) && count($vals) == 3) // Admin->Mailout format.
		{

			if (!is_numeric($vals[1]))        // Email body record number
			{
				$errors[] = 'Bad body record: ' . $vals[1];
			}

			if (!is_numeric($vals[2]))        // Email recipient table record number
			{
				$errors[] = 'Bad recipient record: ' . $vals[2];
			}

			$vals[0] = intval($vals[0]);
			$vals[1] = intval($vals[1]);
			$vals[2] = intval($vals[2]);

			if (empty($errors))
			{
				$this->checkDB(1); // Look up in mailer DB if no errors so far

				// Boundary: kept on the sanctioned bound execute() - the guard distinguishes a query
				// ERROR (logs 'Not found') from a zero-row result but still fetch()es;
				// builder fetchRow() returns array() for both, conflating the two.
				if (false === ($this->db->execute(
						"SELECT mr.`mail_recipient_id`, mr.`mail_recipient_email`, mr.`mail_recipient_name`, mr.mail_target_info,
					mc.mail_create_date, mc.mail_start_send, mc.mail_end_send, mc.`mail_title`, mc.`mail_subject`, mc.`mail_creator`, mc.`mail_other` FROM `#mail_recipients` AS mr
					LEFT JOIN `#mail_content` as mc ON mr.`mail_detail_id` = mc.`mail_source_id`
						WHERE mr.`mail_target_id` = :targetId AND mc.`mail_source_id` = :sourceId",
						array('targetId' => (int) $vals[2], 'sourceId' => (int) $vals[1]))))
				{    // Invalid mailer record
					$errors[] = 'Not found in DB: ' . $vals[1] . '/' . $vals[2];
				}

				$row = $this->db->fetch();

				$row = $this->dbToBoth($row);

				$bounceInfo = $row;

				if ($emailAddress && ($emailAddress != $row['mail_recipient_email'])) // Email address mismatch
				{
					$errors[] = 'Email address mismatch: ' . $emailAddress . '/' . $row['mail_recipient_email'];
				}

				if ($uid != $row['mail_recipient_id'])    // User ID mismatch
				{
					$errors[] = 'User ID mismatch: ' . $uid . '/' . $row['mail_recipient_id'];
				}

				if (count($errors) == 0) // All passed - can update mailout databases
				{
					$bounceInfo['mail_source_id'] = $vals[1];
					$bounceInfo['mail_target_id'] = $vals[2];
					$bounceInfo['mail_recipient_id'] = $uid;
					$bounceInfo['mail_recipient_name'] = $row['mail_recipient_name'];


					$bounceUpdated = $this->db->createQueryBuilder()->update('mail_content')
						->increment('mail_bounce_count', 1)
						->where('mail_source_id', (int) $vals[1])
						->execute();
					if (!$bounceUpdated)
					{
						e107::getLog()->add('Unable to increment bounce-count on mail_source_id=' . $vals[1], $bounceInfo, E_LOG_FATAL, 'BOUNCE', LOG_TO_ROLLING);
					}


					$recipUpdated = $this->db->createQueryBuilder()->update('mail_recipients')
						->set('mail_status', MAIL_STATUS_BOUNCED)
						->where('mail_target_id', (int) $vals[2])
						->execute();
					if (!$recipUpdated)
					{
						e107::getLog()->add('Unable to update recipient mail_status to bounce on mail_target_id = ' . $vals[2], $bounceInfo, E_LOG_FATAL, 'BOUNCE', LOG_TO_ROLLING);
					}

					$addons = $this->selectorAddons($row); // trigger e_mailout.php addons. 'bounce' method.
					foreach ($addons as $plug)
					{
						if ($plug == 'core')
						{
							if ($uid > 0 && ($err = e107::getUserSession()->userStatusUpdate('bounce', $uid, $emailAddress)))
							{
								$errors[] = $err;
							}

						}
						else
						{
							if ($cls = e107::getAddon($plug, 'e_mailout'))
							{
								if (e107::callMethod($cls, 'bounce', $bounceInfo) === false)
								{
									e107::getLog()->add($plug . ' bounce process failed', $bounceInfo, E_LOG_FATAL, 'BOUNCE', LOG_TO_ROLLING);
								}
							}

						}
					}
				}


				//	echo e107::getMessage()->render();
				//	print_a($bounceInfo);


			}
		}
		elseif ((count($vals) != 1) && (count($vals) != 3)) // invalid e107-id header.
		{
			$errors[] = 'Bad element count: ' . count($vals);
		}
		elseif (empty($errors) && $uid > 0) // Update the user table for user_id = $uid;
		{
			// require_once(e_HANDLER.'user_handler.php');
			$err = e107::getUserSession()->userStatusUpdate('bounce', $uid, $emailAddress);
			if ($err)
			{
				$errors[] = $err;
			}
		}

		if (!empty($errors))
		{
			$logErrors = $bounceInfo;
			$logErrors['user_id'] = $uid;
			$logErrors['mailshot'] = varset($vals[1]);
			$logErrors['mailshot_recipient'] = varset($vals[2]);
			$logErrors['errors'] = $errors;
			$logErrors['email'] = $emailAddress;
			$logErrors['bounceString'] = $bounceString;
			$logString = $bounceString . ' (' . $emailAddress . ')[!br!]' . implode('[!br!]', $errors) . implode('[!br!]', $bounceInfo);
			//	e107::getAdminLog()->addEvent(10,-1,'BOUNCE','Bounce receive error',$logString, FALSE,LOG_TO_ROLLING);
			e107::getLog()->add('Bounce receive error', $logErrors, E_LOG_WARNING, 'BOUNCE', LOG_TO_ROLLING);

			return $errors;
		}
		else
		{
			//	e107::getAdminLog()->addEvent(10,-1,'BOUNCE','Bounce received/logged',$bounceInfo, FALSE,LOG_TO_ROLLING);
			e107::getLog()->add('Bounce received/logged', $bounceInfo, E_LOG_INFORMATIVE, 'BOUNCE', LOG_TO_ROLLING);
		}


		e107::getEvent()->trigger('mailbounce', $bounceInfo);

		return false;
	}


	/**
	 * Does a query to select one or more emails for which status is required.
	 * @param $start - sets the offset of the first email to return based on the search criteria
	 * @param $count - sets the maximum number of emails to return
	 * @param $fields - allows selection of which db fields are returned in each result
	 * @param $filters - array contains filter/selection criteria - basically setting limits on each field
	 * @return Returns number of records found (maximum $count); FALSE on error
	 */
	public function selectEmailStatus($start = 0, $count = 0, $fields = '*', $filters = false, $orderField = 'mail_source_id', $sortOrder = 'asc')
	{

		$this->checkDB(1);            // Make sure DB object created
		if (!is_array($filters) && $filters)
		{    // Assume a textual email type
			switch ($filters)
			{
				case 'pending' :
					$filters = array('`mail_content_status` = ' . MAIL_STATUS_PENDING);
					break;
				case 'held' :
					$filters = array('`mail_content_status` = ' . MAIL_STATUS_HELD);
					break;
				case 'pendingheld' :
					$filters = array('((`mail_content_status` = ' . MAIL_STATUS_PENDING . ') OR (`mail_content_status` = ' . MAIL_STATUS_HELD . '))');
					break;
				case 'sent' :
					$filters = array('`mail_content_status` = ' . MAIL_STATUS_SENT);
					break;
				case 'allcomplete' :
					$filters = array('((`mail_content_status` = ' . MAIL_STATUS_SENT . ') OR (`mail_content_status` = ' . MAIL_STATUS_PARTIAL . ') OR (`mail_content_status` = ' . MAIL_STATUS_CANCELLED . '))');
					break;
				case 'failed' :
					$filters = array('`mail_content_status` = ' . MAIL_STATUS_FAILED);
					break;
				case 'saved' :
					$filters = array('`mail_content_status` = ' . MAIL_STATUS_SAVED);
					break;
			}
		}
		if (!is_array($filters))
		{
			$filters = array();
		}
		// $fields is a developer-supplied column list (no request input); validate
		// it fail-closed so it can be embedded in the SQL_CALC_FOUND_ROWS query.
		$safeFields = $this->validateFieldList($this->db, $fields);
		$query = "SELECT SQL_CALC_FOUND_ROWS {$safeFields} FROM `#mail_content`";
		if (count($filters))
		{
			$query .= ' WHERE ' . implode(' AND ', $filters);
		}
		if ($orderField)
		{
			// $orderField is a column identifier (cannot be bound); validate it.
			$safeOrderField = $this->db->quoteIdentifier($orderField);
			if ($safeOrderField === false)
			{
				$safeOrderField = '`mail_source_id`';
			}
			$query .= " ORDER BY " . $safeOrderField;
		}
		if ($sortOrder)
		{
			$sortOrder = strtoupper($sortOrder);
			$query .= ($sortOrder == 'DESC') ? ' DESC' : ' ASC';
		}
		if ($count)
		{
			$query .= " LIMIT " . (int) $start . ", " . (int) $count;
		}
		//echo "{$start}, {$count} Mail query: {$query}<br />";
		$result = $this->db->execute($query);
		if ($result !== false)
		{
			$this->queryCount[1] = $this->db->total_results;            // Save number of records found
		}
		else
		{
			$this->queryCount[1] = 0;
		}

		return $result;
	}


	/**
	 * Returns the total number of records matching the search done in the most recent call to selectEmailStatus()
	 * @return int - number of emails matching criteria
	 */
	public function getEmailCount()
	{

		return $this->queryCount[1];
	}


	/**
	 * Returns the detail of the next email which satisfies the query done in selectEmailStatus()
	 * @return bool|array Returns an array of data relating to a single email if available (in 'flat' format). FALSE on no data or error
	 */
	public function getNextEmailStatus()
	{

		$result = $this->db->fetch();
		if (is_array($result))
		{
			return $this->dbToMail($result);
		}

		return false;
	}


	/**
	 * Does a query to select from the list of email targets which have been used
	 * @param $start - sets the offset of the first email to return based on the search criteria
	 * @param $count - sets the maximum number of emails to return
	 * @param $fields - allows selection of which db fields are returned in each result
	 * @param $filters - array contains filter/selection criteria
	 *                'handle=nn' picks out a specific email
	 * @return Returns number of records found; FALSE on error
	 */
	public function selectTargetStatus($handle, $start = 0, $count = 0, $fields = '*', $filters = false, $orderField = 'mail_target_id', $sortOrder = 'asc')
	{

		$handle = intval($handle);
		if ($filters === false)
		{
			$filters = array();
		}        // Might not need this line

		$this->checkDB(2);            // Make sure DB object created

		// TODO: Implement filters if needed
		// $fields is a developer-supplied column list (no request input); validate
		// it fail-closed so it can be embedded in the SQL_CALC_FOUND_ROWS query.
		$safeFields = $this->validateFieldList($this->db2, $fields);
		$query = "SELECT SQL_CALC_FOUND_ROWS {$safeFields} FROM `#mail_recipients` WHERE `mail_detail_id`=" . (int) $handle;
		if ($orderField)
		{
			// $orderField is a column identifier (cannot be bound); validate it.
			$safeOrderField = $this->db2->quoteIdentifier($orderField);
			if ($safeOrderField === false)
			{
				$safeOrderField = '`mail_source_id`';
			}
			$query .= " ORDER BY " . $safeOrderField;
		}
		if ($sortOrder)
		{
			$sortOrder = strtoupper($sortOrder);
			$query .= ($sortOrder == 'DESC') ? ' DESC' : ' ASC';
		}
		if ($count)
		{
			$query .= " LIMIT " . (int) $start . ", " . (int) $count;
		}
//		echo "{$start}, {$count} Target query: {$query}<br />";
		$result = $this->db2->execute($query);
		if ($result !== false)
		{
			$this->queryCount[2] = $this->db2->total_results;            // Save number of records found
		}
		else
		{
			$this->queryCount[2] = 0;
		}

//		echo "Result: {$result}.  Total: {$this->queryCount[2]}<br />";
		return $result;
	}


	/**
	 * Returns the total number of records matching the search done in the most recent call to selectTargetStatus()
	 * @return int - number of emails matching criteria
	 */
	public function getTargetCount()
	{

		return $this->queryCount[2];
	}


	/**
	 * Returns the detail of the next recipient which satisfies the query done in selectTargetStatus()
	 * @return array|false Returns an array of data relating to a single email if available (in 'flat' format). FALSE on no data or error
	 */
	public function getNextTargetStatus()
	{
		$result = $this->db2->fetch();
		if (is_array($result))
		{
			return $this->dbToTarget($result);
		}

		return false;
	}



//-----------------------------------------------------
//		Function call to send a templated email
//-----------------------------------------------------

	/**
	 *    Send an email to any number of recipients, using a template
	 *
	 *    The template may contain normal shortcodes, which must already have been loaded. @param array|string $templateName - if a string, the name of the template - information is loaded from theme and default templates.
	 *                    - if an array, template data as returned by gettemplateInfo() (and defined in the template files)
	 *            - if empty, sends a simple email using the default template (much as the original sendemail() function in mail.php)
	 * @param array $emailData - defines the email information (generally as the 'mail_content' and 'mail_other' info above):
	 *                    $emailData = array(
	 * 'mail_create_app' => 'notify',
	 * 'mail_title' => 'NOTIFY',
	 * 'mail_subject' => $subject,
	 * 'mail_sender_email' => $pref['siteadminemail'],
	 * 'mail_sender_name'    => $pref['siteadmin'],
	 * 'mail_send_style'    => 'textonly',
	 * 'mail_notify_complete' => 0,            // NEVER notify when this email sent!!!!!
	 * 'mail_body' => $message
	 * );
	 * @param array|string $recipientData - if a string, its the email address of a single recipient.
	 *        - if an array, each entry is the data for a single recipient, as the 'mail_recipients' definition above
	 *                                    $recipientData = array('mail_recipient_id' => $row['user_id'],
	 * 'mail_recipient_name' => $row['user_name'],
	 * 'mail_recipient_email' => $row['user_email']
	 * );
	 *                        ....and other data as appropriate
	 * @param boolean|array $options - any additional parameters to be passed to the mailer - as accepted by arraySet method.
	 *            These parameters will override any defaults, and any set in the template
	 *    if ($options['mail_force_queue'] is TRUE, the mail will be added to the queue regardless of the number of recipients
	 *
	 * @return boolean TRUE if either added to queue, or sent, successfully (does NOT indicate receipt). FALSE on any error
	 *        (Note that with a small number of recipients FALSE indicates that one or more emails weren't sent - some may have been sent successfully)
	 * @see e107_themes/email_template.php
	 *
	 *    The template (or other body text) may also contain field names in the form |USER_NAME| (as used in the bulk mailer edit page). These are
	 *    filled in from $templateData - field name corresponds to the array index name (case-sensitive)
	 *
	 *    The template definition may contain an array $template['email_overrides'] of values which override normal mailer settings.
	 *
	 *    The template definition MUST contain a template variable $template['email_body']
	 *
	 *    In general, any template definition which isn't overridden uses the default which should be specified in e_THEME.'templates/email_templates.php'
	 *
	 *    There is a presumption that the email is being templated because it contains HTML, although this isn't mandatory.
	 *
	 *    Any language string constants required in the template must be defined either by loading the requisite language file prior to calling this
	 *    routine, or by loading them in the template file.
	 *
	 */

	public function sendEmails($templateName, $emailData, $recipientData, $options = false)
	{

		$log = e107::getLog();
		$log->addDebug(print_r($emailData, true), true);
		$log->addDebug(print_r($recipientData, true), true);
		$log->toFile('mail_manager', 'Mail Manager Log', true);

		if (!is_array($emailData))
		{
			return false;
		}

		if (!is_array($recipientData))
		{
			$recipientData = array(array('mail_recipient_email' => $recipientData, 'mail_recipient_name' => $recipientData));
		}

		$emailData['mail_content_status'] = MAIL_STATUS_TEMP;

		if ($templateName == '')
		{
			$templateName = varset($emailData['mail_send_style'], 'textonly');        // Safest default if nothing specified
		}

		$templateName = trim($templateName);
		if ($templateName == '')
		{
			return false;
		}

		$this->currentMailBody = $emailData['mail_body'];            // In case we send immediately
		$this->currentTextBody = strip_tags($emailData['mail_body']);

		//		$emailData['mail_body_templated'] 	= $ourTemplate->mainBodyText;
		//		$emailData['mail_body_alt'] 		= $ourTemplate->altBodyText;

		//if (!isset($emailData['mail_overrides']))
		//	{
		// $emailData['mail_overrides'] = $ourTemplate->lastTemplateData['email_overrides'];
		//	}

		if (!empty($emailData['template'])) // Quick Fix for new email template standards.
		{
			$this->currentMailBody = $emailData['mail_body'];
			unset($emailData['mail_body_templated']);

			if ($this->debugMode)
			{
				echo "<h4>" . $emailData['template'] . " Template detected</h4>";
			}
		}


		$forceQueue = false;

		if (is_array($options) && isset($options['mail_force_queue']))
		{
			$forceQueue = $options['mail_force_queue'];
			unset($options['mail_force_queue']);
		}

		if ($this->debugMode)
		{

			echo "<h4>" . __CLASS__ . " :: " . __METHOD__ . " - Line " . __LINE__ . "</h4>";
			print_a($emailData);
			print_a($recipientData);

		}

		if ((count($recipientData) <= 5) && !$forceQueue)    // Arbitrary upper limit for sending multiple emails immediately
		{
			if ($this->mailer == null)
			{
				e107_require_once(e_HANDLER . 'mail.php');
				$this->mailer = new e107Email($options);
			}
			$tempResult = true;
			$eCount = 0;

			// @TODO: Generate alt text etc


			foreach ($recipientData as $recip)
			{
				// Fill in other bits of email
				//	$emailData['mail_target_info'] = $recip	;
				$merged = array_merge($emailData, $recip);
				$mailToSend = $this->makeEmailBlock($merged);            // Substitute mail-specific variables, attachments etc
				/*
								echo "<h2>MERGED</h2>";
								print_a($merged);
								echo "<h2>RETURNED</h2>";
								print_a($mailToSend);
								echo "<hr />";
								continue;

						*/
				if ($this->mailer->sendEmail($recip['mail_recipient_email'], $recip['mail_recipient_name'], $mailToSend, true) !== true)
				{
					$tempResult = false;
					if ($this->debugMode)
					{
						echo "<h4>Failed to send to: " . e107::getParser()->attributeValue($recip['mail_recipient_email'] . " [" . $recip['mail_recipient_name'] . "]") . "</h4>";
						print_a($mailToSend);
					}
				}
				else
				{    // Success here
					if ($this->debugMode)
					{
						echo "<h4>Mail Sent successfully to: " . e107::getParser()->attributeValue($recip['mail_recipient_email'] . " [" . $recip['mail_recipient_name'] . "]") . "</h4>";
						print_a($mailToSend);
					}
					if ($eCount == 0)
					{    // Only send these on first email - otherwise someone could get inundated!
						unset($emailData['mail_copy_to']);
						unset($emailData['mail_bcopy_to']);
					}
					$eCount++;        // Count number of successful emails sent
				}
			}

			return $tempResult;
		}


		// ----------- Too many recipients to send at once - add to the emailing queue ---------------- //


		// @TODO - handle any other relevant $options fields
		$emailData['mail_total_count'] = count($recipientData);

		$result = $this->saveEmail($emailData, true);

		if ($result === false)
		{
			// TODO: Handle error
			return false;            // Probably nothing else we can do
		}
		elseif (is_numeric($result))
		{
			$mailMainID = $emailData['mail_source_id'] = $result;
		}
		else
		{
			// TODO: Handle strange error
			return false;            // Probably nothing else we can do
		}
		$this->mailInitCounters($mailMainID);            // Initialise counters for emails added

		// Now add email addresses to the list
		foreach ($recipientData as $email)
		{
			$result = $this->mailAddNoDup($mailMainID, $email, MAIL_STATUS_TEMP);
		}
		$this->mailUpdateCounters($mailMainID);            // Update the counters
		$counters = $this->mailRetrieveCounters($mailMainID);        // Retrieve the counters
		if ($counters['add'] == 0)
		{
			$this->deleteEmail($mailMainID);            // Probably a fault, but precautionary - delete email
			// Don't treat as an error if no recipients
		}
		else
		{
			$this->activateEmail($mailMainID, false);                    // Actually mark the email for sending
		}

		return true;
	}

}


