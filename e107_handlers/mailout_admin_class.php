<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2017 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Mailout - admin-related functions
 *
 */

/**
 *    Various admin-related mailout functions, mostly to do with creating and
 * handling forms.
 *
 * @package     e107
 * @subpackage    e107_handlers
 */

/*
 TODO:
 1. Use API to downloads plugin to get available files (when available)
 2. Fuller checking prior to send
 3. May want more control over date display format
 4. Use new date picker
 */

if (!defined('e107_INIT'))
{
	exit;
}

define('MAIL_ADMIN_DEBUG', true);

require_once(e_HANDLER . 'mail_manager_class.php');


/**
 *
 */
class mailoutAdminClass extends e107MailManager
{

	/**
	 * Stands in the preferences form for a stored SMTP password, and is read on the
	 * way back as an instruction to leave the stored one where it is.
	 */
	const SMTP_PASSWORD_UNCHANGED = '••••••••';

	public $_cal = array();
	protected $mode;
	// So we know what the current task is
	protected $mailHandlers = array();
	protected $showFrom = 0;
	protected $showCount = 10;
	protected $sortField = 'mail_source_id';
	protected $sortOrder = 'asc';
	protected $fieldPref = array();
	protected $userCache = array();

	// Definitions associated with each column which might be displayed. (Compatible
	// with forms-based display)
	// Fields are displayed in the order listed.
	// Can also have:	width
	//					type
	//					thclass
	protected $fields = array(
		'mail_recipients' => array(
			'mail_target_id'       => array(
				'title'   => LAN_MAILOUT_143,
				'thclass' => 'center',
				'forced'  => true
			),
			'mail_recipient_id'    => array(
				'title'   => LAN_MAILOUT_142,
				'thclass' => 'center'
			),
			'mail_recipient_name'  => array(
				'title'  => LAN_MAILOUT_141,
				'forced' => true
			),
			'mail_recipient_email' => array(
				'title'   => LAN_MAILOUT_140,
				'thclass' => 'left',
				'forced'  => true
			),
			'mail_status'          => array(
				'title'   => LAN_MAILOUT_138,
				'thclass' => 'center',
				'proc'    => 'contentstatus'
			),
			'mail_detail_id'       => array('title' => LAN_MAILOUT_137),
			'mail_send_date'       => array(
				'title' => LAN_MAILOUT_139,
				'proc'  => 'sdatetime'
			),
			'mail_target_info'     => array(
				'title' => LAN_MAILOUT_148,
				'proc'  => 'array'
			),
			'options'              => array(
				'title'  => LAN_OPTIONS,
				'forced' => true
			)
		),
		'mail_content'    => array(
			'mail_source_id'       => array(
				'title'   => LAN_MAILOUT_137,
				'thclass' => 'center',
				'forced'  => true
			),
			'mail_title'           => array(
				'title'  => LAN_TITLE,
				'forced' => true
			),
			'mail_subject'         => array(
				'title'  => LAN_MAILOUT_06,
				'forced' => true
			),
			'mail_content_status'  => array(
				'title'   => LAN_MAILOUT_136,
				'thclass' => 'center',
				'proc'    => 'contentstatus'
			),
			'mail_togo_count'      => array('title' => LAN_MAILOUT_83),
			'mail_sent_count'      => array('title' => LAN_MAILOUT_82),
			'mail_fail_count'      => array('title' => LAN_MAILOUT_128),
			'mail_bounce_count'    => array('title' => LAN_MAILOUT_144),
			'mail_start_send'      => array(
				'title' => LAN_MAILOUT_131,
				'proc'  => 'sdatetime'
			),
			'mail_end_send'        => array(
				'title' => LAN_MAILOUT_132,
				'proc'  => 'sdatetime'
			),
			'mail_create_date'     => array(
				'title' => LAN_MAILOUT_130,
				'proc'  => 'sdatetime'
			),
			'mail_creator'         => array(
				'title' => LAN_MAILOUT_85,
				'proc'  => 'username'
			),
			'mail_create_app'      => array('title' => LAN_SOURCE),
			'mail_e107_priority'   => array('title' => LAN_MAILOUT_134),
			'mail_notify_complete' => array(
				'title'  => LAN_MAILOUT_243,
				'nolist' => 'TRUE'
			),
			'mail_last_date'       => array(
				'title' => LAN_MAILOUT_129,
				'proc'  => 'sdatetime'
			),
			'mail_body'            => array(
				'title' => LAN_MAILOUT_100,
				'proc'  => 'trunc200'
			),
			'mail_body_templated'  => array(
				'title' => LAN_MAILOUT_257,
				'proc'  => 'chars'
			),
			//	'mail_other' = array('title' => LAN_MAILOUT_84),
			'mail_sender_email'    => array('title' => LAN_MAILOUT_149),
			'mail_sender_name'     => array('title' => LAN_MAILOUT_150),
			'mail_copy_to'         => array('title' => LAN_MAILOUT_151),
			'mail_bcopy_to'        => array('title' => LAN_MAILOUT_152),
			'mail_attach'          => array('title' => LAN_MAILOUT_153),
			'mail_send_style'      => array('title' => LAN_MAILOUT_154),
			'mail_selectors'       => array(
				'title'  => LAN_MAILOUT_155,
				'proc'   => 'selectors',
				'nolist' => 'TRUE'
			),
			'mail_include_images'  => array(
				'title' => LAN_MAILOUT_224,
				'proc'  => 'yesno'
			),
			'options'              => array(
				'title'  => LAN_OPTIONS,
				'forced' => true
			)
		)
	);

	// List of fields to be hidden for each action ('nolist' attribute true)
	protected $hideFields = array(
		'orphans'    => array(),
		'saved'      => 'mail_content_status,mail_togo_count,mail_sent_count,mail_fail_count,mail_bounce_count,mail_start_send,mail_end_send,mail_e107_priority,mail_notify_complete,mail_last_date,mail_selectors',
		'sent'       => 'mail_togo_count,mail_last_date,mail_selectors,mail_notify_complete',
		//		'pending'  =>
		// 'mail_togo_count,mail_sent_count,mail_fail_count,mail_bounce_count,mail_start_send,mail_end_send,mail_e107_priority,mail_last_date,mail_selectors',
		'pending'    => 'mail_start_send,mail_end_send,mail_e107_priority,mail_notify_complete,mail_last_date,mail_selectors',
		'held'       => 'mail_sent_count,mail_fail_count,mail_bounce_count,mail_start_send,mail_end_send,mail_e107_priority,mail_notify_complete,mail_last_date,mail_selectors',
		'resend'     => 'mail_Selectors,mail_notify_complete',
		'recipients' => 'mail_detail_id'
	);

	// Array of info associated with each task we might do
	protected $tasks = array(
		'makemail'    => array(
			'title'        => LAN_MAILOUT_190,
			'defaultSort'  => '',
			'defaultTable' => ''
		),
		'saved'       => array(
			'title'        => LAN_MAILOUT_191,
			'defaultSort'  => 'mail_source_id',
			'defaultTable' => 'mail_content'
		),
		'marksend'    => array(
			'title'        => 'Internal: marksend',
			'defaultSort'  => 'mail_source_id',
			'defaultTable' => 'mail_content'
		),
		'sent'        => array(
			'title'        => LAN_MAILOUT_192,
			'defaultSort'  => 'mail_source_id',
			'defaultTable' => 'mail_content'
		),
		'pending'     => array(
			'title'        => LAN_MAILOUT_193,
			'defaultSort'  => 'mail_source_id',
			'defaultTable' => 'mail_content'
		),
		'held'        => array(
			'title'        => LAN_MAILOUT_194,
			'defaultSort'  => 'mail_source_id',
			'defaultTable' => 'mail_content'
		),
		'recipients'  => array(
			'title'        => LAN_MAILOUT_173,
			'defaultSort'  => 'mail_recipient_email',
			'defaultTable' => 'mail_recipients'
		),
		'mailtargets' => array(
			'title'        => LAN_MAILOUT_173,
			'defaultSort'  => 'mail_recipient_email',
			'defaultTable' => 'mail_recipients'
		),
		'prefs'       => array(
			'title'        => ADLAN_40,
			'defaultSort'  => '',
			'defaultTable' => ''
		),
		'maint'       => array(
			'title'        => ADLAN_40,
			'defaultSort'  => '',
			'defaultTable' => ''
		)
	);

	// Options for mail listing dropdown - actions apertaining to a stored email
	protected $modeOptions = array(
		'saved'      => array(
			'mailedit'         => LAN_MAILOUT_163,
			'maildelete'       => LAN_DELETE,
			'mailshowtemplate' => LAN_MAILOUT_254
		),
		'pending'    => array(
			'mailsendimmediately' => "Send Immediately",
			'mailhold'            => LAN_MAILOUT_159,
			'mailcancel'          => LAN_MAILOUT_160,
			'mailtargets'         => LAN_MAILOUT_181
		),
		'held'       => array(
			'mailsendnow' => LAN_MAILOUT_158,
			'mailcancel'  => LAN_MAILOUT_160,
			'mailtargets' => LAN_MAILOUT_181
		),
		'sent'       => array(
			'mailcopy'    => LAN_MAILOUT_251,
			'maildelete'  => LAN_DELETE,
			'mailtargets' => LAN_MAILOUT_181
		),
		'recipients' => array('mailonedelete' => LAN_DELETE)
	);

	// List of fields to be included in email display for various options
	protected $mailDetailDisplay = array(
		'basic'    => array(
			'mail_source_id' => 1,
			'mail_title'     => 1,
			'mail_subject'   => 1,
			'mail_body'      => 200
		),
		'send'     => array(
			'mail_source_id'  => 1,
			'mail_title'      => 1,
			'mail_subject'    => 1,
			'mail_body'       => 500,
			'mail_send_style' => 1
		),
		'template' => array(
			'mail_source_id'      => 1,
			'mail_title'          => 1,
			'mail_subject'        => 1,
			'mail_body'           => 200,
			'mail_body_templated' => 'chars'
		),
	);

	/**
	 * Constructor
	 *
	 *
	 * @return void
	 */
	public function __construct($mode = '')
	{

		parent::__construct();

		$dbTable = '';
		if (isset($this->tasks[$mode]))
		{
			$dbTable = $this->tasks[$mode]['defaultTable'];
		}
		if (isset($_GET['frm']))
		{
			$temp = intval($_GET['frm']);
			if ($temp < 0)
			{
				$temp = 0;
			}
			$this->showFrom = $temp;
		}
		if (isset($_GET['count']))
		{
			$temp = min(intval($_GET['count']), 50);
			// Limit to 50 per page
			$temp = max($temp, 5);
			// ...and minimum 5 per page
			$this->showCount = $temp;
		}
		if (isset($_GET['fld']))
		{
			$temp = e107::getParser()->toDB($_GET['fld']);
			if (is_array($this->fields[$dbTable][$temp]))
			{
				$this->sortField = $temp;
			}
		}
		if (isset($_GET['asc']))
		{
			$temp = strtolower(e107::getParser()->toDB($_GET['asc']));
			if (($temp == 'asc') || ($temp == 'desc'))
			{
				$this->sortOrder = $temp;
			}
		}
		$this->newMode($mode);
	}

	/**
	 * Set up new mode
	 *
	 * @param $mode - display mode
	 * @return void
	 */
	public function newMode($mode = '')
	{

		global $user_pref;
		$this->mode = $mode;
		$curTable = varset($this->tasks[$this->mode]['defaultTable']);
		if ($curTable)
		{
			if (isset($user_pref['admin_mailout_columns'][$mode]) && is_array($user_pref['admin_mailout_columns'][$mode]))
			{
				// Use saved list of fields to view if it exists
				$this->fieldPref = $user_pref['admin_mailout_columns'][$mode];
			}
			else
			{
				// Default list is minimal fields only
				$this->fieldPref = array();
				foreach ($this->fields[$curTable] as $f => $v)
				{
					if (vartrue($v['forced']))
					{
						$this->fieldPref[] = $f;
					}
				}
			}
		}

		// Possibly the sort field needs changing
		if (!isset($this->fields[$curTable][$this->sortField]))
		{
			$this->sortField = varset($this->tasks[$mode]['defaultSort']);
		}

		// Now hide any fields that need to be for this mode
		if (isset($this->hideFields[$mode]))
		{
			$hideList = array_flip(explode(',', $this->hideFields[$mode]));
			foreach ($this->fields[$curTable] as $f => $v)
			{
				$this->fields[$curTable][$f]['nolist'] = isset($hideList[$f]);
			}
			foreach ($this->fieldPref as $k => $v)// Remove from list of active fields
				// (shouldn't often do anything)
			{
				if (isset($hideList[$v]))
				{
					unset($this->fieldPref[$k]);
				}
			}
		}
	}

	/**
	 * Calculate the list of fields (columns) to be displayed for a given mode
	 *
	 * @param string $mode - display mode
	 * @param boolean $noOptions - set TRUE to suppress inclusion of any 'options'
	 * column. FALSE to include 'options' (default)
	 * @return array|false of field definitions
	 */
	protected function calcFieldSpec($mode, $noOptions = false)
	{

		if (!isset($this->tasks[$mode]))
		{
			echo "CalcfieldSpec({$mode}) - programming bungle<br />";

			return false;
		}

		$ret = array();
		$curTable = $this->tasks[$this->mode]['defaultTable'];
		foreach ($this->fields[$curTable] as $f => $v)
		{
			if ((vartrue($v['forced']) && !vartrue($v['nolist'])) || in_array($f, $this->fieldPref))
			{
				if (($f != 'options') || ($noOptions === false))
				{
					$ret[] = $f;
				}
			}
		}

		return $ret;
	}

	/**
	 * Save the column visibility prefs for this mode
	 *
	 * @param $target - display mode
	 * @return none
	 */
	/**
	 *    Get the user name associated with a user ID.
	 *    The result is cached in case required again
	 *
	 * @param int $uid - User ID
	 *
	 * @return string with user name and user login name (UID if user not found)
	 */
	protected function getUserName($uid)
	{

		if (!isset($this->userCache[$uid]))
		{
			// Look up user
			$this->checkDB(2);
			// Make sure DB object created
			$row = $this->db2->createQueryBuilder()
				->select('user_name', 'user_loginname')->from('user')
				->where('user_id', (int) $uid)
				->fetchRow();
			if ($row)
			{
				$this->userCache[$uid] = $row['user_name'] . ' (' . $row['user_loginname'] . ')';
			}
			else
			{
				$this->userCache[$uid] = 'UID: ' . $uid;
			}
		}

		return $this->userCache[$uid];
	}

	/**
	 * Generate the HTML for displaying actions box for emails
	 *
	 * Options given depend on $mode (saved|sent|pending|held), and also values in
	 * the email data.
	 *
	 * @param array $mailData - array of email-related info
	 * @return string HTML for display
	 */
	public function makeMailOptions($mode, $mailData)
	{

		if (!is_numeric($mailData['mail_source_id']) || ($mailData['mail_source_id'] == 0))
		{
			echo "makeMailOptions ({$mode}): Programming bungle!";
			print_a($mailData);

			return 'Error';
		}
		$text = "<select name='mailaction[{$mailData['mail_source_id']}]' onchange='this.form.submit()' class='tbox form-control' style='width:90%'>\n
				<option selected='selected' value=''>&nbsp;</option>\n";
		foreach ($this->modeOptions[$mode] as $key => $val)
		{
			$text .= "<option value='{$key}'>{$val}</option>\n";
		}
		$text .= "</select>\n";

		return $text;
	}

	/**
	 * Generate the HTML for displaying actions box for emails
	 *
	 * Options given depend on $mode, and also values in the email data.
	 * @param string $mode
	 * @param $targetData - array of email-related info
	 * @return string HTML for display
	 */
	public function makeTargetOptions($mode, $targetData)
	{

		if (!is_numeric($targetData['mail_target_id']) || ($targetData['mail_target_id'] == 0))
		{
			echo "makeTargetOptions ({$mode}): Programming bungle!";
			print_a($targetData);

			return 'Error';
		}
		$text = "<select name='targetaction[{$targetData['mail_target_id']}]' onchange='this.form.submit()' class='tbox form-control' style='width:90%'>\n
				<option selected='selected' value=''>&nbsp;</option>\n";
		foreach ($this->modeOptions[$mode] as $key => $val)
		{
			$text .= "<option value='{$key}'>{$val}</option>\n";
		}
		$text .= "</select>\n";

		return $text;
	}

	/**
	 * Generate the HTML for displaying email selection fields
	 *
	 * @param $options - comma-separate string of handlers to load
	 *    'core' - core handler
	 *    plugin name - obvious!
	 *    'all' - obvious!
	 * @return Number of handlers loaded
	 */
	public function loadMailHandlers($options = 'all')
	{

		$pref = e107::getPref();

		$pref['mailout_enabled'] = str_replace('core', 'user', varset($pref['mailout_enabled'])); // BC fix.

		$ret = 0;
		$toLoad = explode(',', $options);

		$active_mailers = explode(',', varset($pref['mailout_enabled'], 'user'));

		//if((in_array('core', $toLoad) || ($options == 'all')) && in_array('core', $active_mailers))
		//	{
		//	require_once (e_HANDLER . 'mailout_class.php');
		//	$this->mailHandlers['core'] = new core_mailout; // Start by loading the core mailout class
		//	$ret++;
		//	}

		if (empty($pref['e_mailout_list']))
		{
			return $ret;
		}


		// Load additional configured handlers e_mailout.php from plugins. 
		foreach ($pref['e_mailout_list'] as $mailer => $v)
		{

			if (isset($pref['plug_installed'][$mailer]) && in_array($mailer, $active_mailers) && (($options == 'all') || in_array($mailer, $toLoad)))
			{
				// Could potentially use this handler - its installed and enabled
				if (!is_readable(e_PLUGIN . $mailer . '/e_mailout.php'))
				{
					echo 'Invalid mailer selected: ' . $mailer . '<br />';
					exit;
				}
				require_once(e_PLUGIN . $mailer . '/e_mailout.php');
				if (varset($mailerIncludeWithDefault, true))
				{
					// Definitely need this plugin
					$mailClass = $mailer . '_mailout';
					$temp = new $mailClass;
					//	$temp = e107::getSingleton($mailClass);
					if ($temp->mailerEnabled)
					{
						$this->mailHandlers[$mailer] = $temp;
						$ret++;
						if (varset($mailerExcludeDefault, false) && isset($this->mailHandlers['core']))
						{
							$this->mailHandlers['core']->mailerEnabled = false;
							// Don't need default (core) handler
							$ret--;
						}
					}
					else
					{
						unset($temp);
					}
				}
			}
		}

		return $ret;
	}

	/**
	 * Generate the HTML for displaying email selection fields
	 *
	 * @param $options - comma-separated string of areas to display:
	 *        plugins - selectors from any available plugins
	 *        cc - field for 'cc' options
	 *        bcc -  field for 'bcc' options
	 *        src=plugname - selector from the specified plugin
	 *        'all' - all available fields
	 * @return string html for display
	 */
	public function emailSelector($options = 'all', $selectorInfo = false)
	{

		$tabs = array();

		// Check for selected email address sources
		if (!$this->mailHandlers)
		{
			$text = "<span class='label label-warning'>" . LAN_MAILOUT_259 . "</span>";
		}

		foreach ($this->mailHandlers as $key => $m)
		{

			if ($m->mailerEnabled)
			{

				$content = $m->showSelect(true, varset($selectorInfo[$key], false));

				if (is_array($content))
				{
					$text = "<table class='table table-bordered table-striped ' style='margin-bottom:0;margin-left:0; margin-top:10px'>
					<colgroup span='2'>
						<col class='col-label' />
						<col class='col-control' />
					</colgroup>
					";

					foreach ($content as $var)
					{
						$text .= "
						<tr>
							<td>" . $var['caption'] . "</td>
							<td class='form-inline'>" . $var['html'] . "</td>
						</tr>";
					}

					$text .= "</table>";

				}
				else
				{
					$text = $content;  //BC (0.8 only) but should be deprecated
				}

				$tabs[$key] = array('caption' => $m->mailerName, 'text' => $text);

			}
		}

		if (count($tabs) < 2) // no tabs if there's only 1 category.
		{
			return $text;
		}


		return e107::getForm()->tabs($tabs);
	}


	/**
	 * Get the selector details from each mail plugin (to add to mail data)
	 *
	 * @return array of selectors - key is the plugin name, value is the selector
	 * data (often itself an array)
	 */
	public function getAllSelectors()
	{

		$ret = array();
		foreach ($this->mailHandlers as $key => $m)
		{
			if ($m->mailerEnabled)
			{
				$ret[$key] = $m->returnSelectors();
			}
		}

		return $ret;
	}

	/**
	 * Creates a 'select' dropdown of userclasses, including the number of members in
	 * each class.
	 *
	 * @param string $name - name for <select>
	 * @param string $curSel - current select value
	 * @return string for display
	 *
	 * @TODO: Doesn't give correct count for core classes where no data initialised
	 */
	public function userClassesTotals($name, $curSel)
	{

		$fixedClasses = array(
			'self'       => LAN_MAILOUT_54,
			'all'        => LAN_MAILOUT_12,
			'unverified' => LAN_MAILOUT_13,
			'admin'      => LAN_MAILOUT_53
		);

		$ret = '';
		$this->checkDB(2);
		// Make sure DB object created
		$ret .= "<select class='tbox form-control' name='{$name}' >
		<option value=''>&nbsp;</option>\n";

		foreach ($fixedClasses as $k => $v)
		{
			$sel = ($k == $curSel) ? " selected='selected'" : '';
			$ret .= "<option value='{$k}'{$sel}>{$v}</option>\n";
		}
		$this->db2->execute("SELECT uc.*, count(u.user_id) AS members
				FROM #userclass_classes AS uc
				LEFT JOIN #user AS u ON u.user_class REGEXP concat('(^|,)',uc.userclass_id,'(,|$)')
				WHERE NOT uc.userclass_id IN (:ucPublic, :ucNobody, :ucReadonly, :ucBots)
				GROUP BY uc.userclass_id
						", array(
			'ucPublic'   => (int) e_UC_PUBLIC,
			'ucNobody'   => (int) e_UC_NOBODY,
			'ucReadonly' => (int) e_UC_READONLY,
			'ucBots'     => (int) e_UC_BOTS
		));
		while ($row = $this->db2->fetch())
		{
			$public = ($row['userclass_editclass'] == e_UC_PUBLIC) ? "(" . LAN_MAILOUT_10 . ")" : "";
			$selected = ($row['userclass_id'] == $curSel) ? " selected='selected'" : '';
			$ret .= "<option value='{$row['userclass_id']}'{$selected} >" . LAN_MAILOUT_55 . " - " . e107::getParser()->storedTextWithoutTags($row['userclass_name']) . "  {$public} [{$row['members']}]</option>\n";
		}
		$ret .= " </select>\n";

		return $ret;
	}

	/**
	 * @return string[] user column => label, what a mail's recipients can be searched by
	 */
	public static function userSearchColumns()
	{
		return array('user_name' => LAN_MAILOUT_43, 'user_login' => LAN_MAILOUT_44, 'user_email' => LAN_MAILOUT_45);
	}

	/**
	 * @param e107_user_extended $extended
	 * @return string[] "ue.user_" and the field's name => the field's name, for every extended field but the system ones
	 */
	public static function extendedSearchColumns(e107_user_extended $extended)
	{
		$columns = array();

		foreach ($extended->fieldDefinitions as $field)
		{
			if ($field['user_extended_struct_text'] != '_system_')
			{
				$columns['ue.user_' . $field['user_extended_struct_name']] = $field['user_extended_struct_name'];
			}
		}

		return $columns;
	}

	/**
	 * What the recipient form was filled in with, as columns to search.
	 *
	 * @param array $selectVals as {@see user_mailout::returnSelectors()} returns it
	 * @param e107_user_extended $extended
	 * @return array|false lists of searches, each its "column" and "value": under "user" the value is part of the column's, under "extended" all of it; false when a search names a column the form does not offer
	 */
	public static function recipientSearches($selectVals, e107_user_extended $extended)
	{
		$searches = array('user' => array(), 'extended' => array());
		$offered = array('user' => self::userSearchColumns(), 'extended' => self::extendedSearchColumns($extended));

		foreach (array('user_search' => 'user', 'extended_1' => 'extended', 'extended_2' => 'extended') as $search => $kind)
		{
			$name = varset($selectVals[$search . '_name'], '');
			$value = varset($selectVals[$search . '_value'], '');

			if ($name === '' || $value === '')
			{
				continue;
			}

			if (!is_string($name) || !isset($offered[$kind][$name]))
			{
				return false;
			}

			$searches[$kind][] = array('column' => $name, 'value' => $value);
		}

		return $searches;
	}

	/**
	 * Creates a 'select' dropdown of non-system user fields
	 *
	 * @param string $list_name - name for <select>
	 * @param string $curval - current select value
	 * @param boolean $add_blank - add a blank line before the options if TRUE
	 * @return false|string for display if any extended fields defined; FALSE if none
	 * available
	 */
	public function ret_extended_field_list($list_name, $curval = '', $add_blank = false)
	{

		$ue = e107::getUserExt();
		// Get the extended field handler
		if (count($ue->fieldDefinitions) == 0)
		{
			return false;
		}
		$ret = "<select name='{$list_name}' class='tbox form-control'>\n";
		if ($add_blank)
		{
			$ret .= "<option value=''>&nbsp;</option>\n";
		}

		foreach (self::extendedSearchColumns($ue) as $value => $name)
		{
			$selected = ($value == $curval) ? " selected='selected'" : '';
			$ret .= "<option value='" . $value . "' {$selected}>" . ucfirst($name) . "</option>\n";
		}
		$ret .= "</select>\n";

		return $ret;
	}

	/**
	 * Creates an array of data from standard $_POST fields
	 *
	 * @param $newMail - set TRUE for initial creation, FALSE when updating
	 * @return array of data
	 */
	public function parseEmailPost($newMail = true)
	{

		$tp = e107::getParser();

		$ret = array(
			'mail_title'          => $_POST['email_title'],
			'mail_subject'        => $_POST['email_subject'],
			'mail_body'           => $_POST['email_body'],
			'mail_sender_email'   => $_POST['email_from_email'],
			'mail_sender_name'    => $_POST['email_from_name'],
			'mail_copy_to'        => $_POST['email_cc'],
			'mail_bcopy_to'       => $_POST['email_bcc'],
			'mail_attach'         => trim($_POST['email_attachment']),
			'mail_send_style'     => varset($_POST['email_send_style'], 'textonly'),
			'mail_include_images' => (isset($_POST['email_include_images']) ? 1 : 0)
		);

		$ret = $tp->toDB($ret);
		// recursive

		if (isset($_POST['mail_source_id']))
		{
			$ret['mail_source_id'] = intval($_POST['mail_source_id']);
		}
		if ($newMail)
		{
			$ret['mail_creator'] = USERID;
			$ret['mail_create_date'] = time();
		}

		return $ret;
	}

	/**
	 * Does some basic checking on email data.
	 *
	 * @param $email - array of data in parseEmailPost() format
	 * @param $fullCheck - TRUE to check all fields that are required (immediately
	 * prior to sending); FALSE to just check a few basics (prior to save)
	 * @return TRUE if OK. Array of error messages if any errors found
	 */
	public function checkEmailPost(&$email, $fullCheck = false)
	{

		$errList = array();
		if (count($email) < 3)
		{
			$errList[] = LAN_MAILOUT_201;

			return $errList;
		}
		if (!trim($email['mail_subject']))
		{
			$errList[] = LAN_MAILOUT_200;
		}
		if (!trim($email['mail_body']))
		{
			$errList[] = LAN_MAILOUT_202;
		}
		if (!trim($email['mail_sender_name']))
		{
			$errList[] = LAN_MAILOUT_203;
		}
		if (!trim($email['mail_sender_email']))
		{
			$errList[] = LAN_MAILOUT_204;
		}
		if (strlen($email['mail_send_style']) == 0)
		{
			// Can be a template name now
			$errList[] = LAN_MAILOUT_205;
			//	break;
		}
		else
		{
			// Get template data, override email settings as appropriate
			require_once(e_HANDLER . 'mail_template_class.php');
			$ourTemplate = new e107MailTemplate();
			$templateName = $email['mail_send_style'];
			if (!$ourTemplate->setNewTemplate($templateName))
			{
				$errList[] = LAN_MAILOUT_207 . ':' . $templateName;
				print_a($ourTemplate);
				// Probably template not found if error
			}
			if (!$ourTemplate->makeEmailBody($email['mail_body'], $email['mail_include_images']))
			{
				$errList[] = LAN_MAILOUT_205 . ':' . $templateName;
				print_a($ourTemplate);
			}
			else
			{
				$email['mail_body_templated'] = $ourTemplate->mainBodyText;
				$email['mail_body_alt'] = $ourTemplate->altBodyText;
				if (count($ourTemplate->lastTemplateData['email_overrides']))
				{
					$email['mail_overrides'] = $ourTemplate->lastTemplateData['email_overrides'];
				}
			}
		}

		if (count($errList) == 0)
		{
			return true;
		}

		return $errList;
	}

	/**
	 * Generate a table which shows some information about an email.
	 * Intended to be part of a 2-column table - includes the row detail, but not the
	 * surrounding table definitions
	 *
	 * @param $mailSource - array of mail information
	 * @param $options - controls how much information is displayed
	 * @return string for display
	 */
	public function showMailDetail(&$mailSource, $options = 'basic')
	{

		$tp = e107::getParser();

		if (!isset($this->mailDetailDisplay[$options]))
		{
			return "<tr><td colspan='2'>Programming bungle - invalid option value: {$options}</td></tr>";
		}

		$text = '';
		foreach ($this->mailDetailDisplay[$options] as $k => $v)
		{
			$text .= '<tr><td>' . $this->fields['mail_content'][$k]['title'] . '</td><td>';
			$val = $mailSource[$k];

			if ($k == 'mail_body')
			{
				//	$text .= print_a($mailSource,true);
				//	$text .= $tp->toHTML($val,true);
				$text .= "<iframe src='" . e_ADMIN . "mailout.php?mode=main&action=preview&id=" . $mailSource['mail_source_id'] . "' width='100%' height='350'>Loading...</iframe>";
				continue;
			}

			if (is_numeric($v))
			{
				$text .= $tp->attributeValue(($v > 1) ? $tp->text_truncate($val, $v, '...') : $val);
			}
			else
			{
				switch ($v)
				{
					case 'username':
						$text .= $this->getUserName($val);
						break;
					case 'sdatetime':
						$text .= $tp->toDate($val, 'short');
						break;
					case 'trunc200':

						$text .= e107::getParser()->text_truncate($val, 200, '...');
						break;
					case 'chars':
						// Show generated html as is
						$text .= htmlspecialchars($val, ENT_COMPAT, 'UTF-8');
						break;
					case 'contentstatus':
						$text .= $this->statusToText($val);
						break;
					case 'selectors':
						$text .= 'cannot display';
						break;
					case 'yesno':
						$text .= $val ? LAN_YES : LAN_NO;
						break;
					case 'default':
					default:
						$text .= $val;
				}
			}
			$text .= '</td></tr>' . "\n";
		}

		return $text;
	}

	/**
	 * Generate the HTML for dropdown to select mail sending style (text/HTML/styled
	 *
	 * @param $curval - current value
	 * @param $name name of item
	 * @return string for display
	 */
	public function sendStyleSelect($curval = '', $name = 'email_send_style', $incTemplates = true)
	{

		$emFormat = array(
			'textonly'  => LAN_MAILOUT_125,
			'texthtml'  => LAN_MAILOUT_126,
			'texttheme' => LAN_MAILOUT_127
		);

		if ($incTemplates)
		{
			$tList = self::getEmailTemplateNames('user');
			foreach ($tList as $key => $val)
			{
				$emFormat[$key] = LAN_TEMPLATE . ": " . $val;
			}
		}

		if (empty($curval))
		{
			$curval = e107::getConfig()->get('mail_sendstyle');

		}


		return e107::getForm()->select($name, $emFormat, $curval, 'required=1&size=xxlarge');

	}

	/**
	 * Generate the HTML to show the mailout form. Used for both sending and editing
	 *
	 * @param $mailSource - array of mail information
	 * @return text for display
	 */

	/**
	 *        Helper function manages the shortcodes which can be inserted
	 */
	function sc_Select($container = 'sc_selector')
	{

		$text = "
		<!-- Start of Shortcode selector -->\n
			<div style='margin-left:0px;margin-right:0px; position:relative;z-index:1000;float:right;display:none' id='{$container}'>
			<div style='position:absolute; bottom:30px; right:125px'>
			<table class='fborder' style='background-color: #fff'>
			<tr><td>
			<select class='tbox form-control' name='sc_sel' onchange=\"addtext(this.value); this.selectedIndex= 0; expandit('{$container}')\">
			<option value=''> -- </option>\n";

		$sc = array(
			'|DISPLAYNAME|'   => LAN_MAILOUT_14,
			'|USERNAME|'      => LAN_MAILOUT_16,
			'|SIGNUP_LINK|'   => LAN_MAILOUT_17,
			'|USERID|'        => LAN_MAILOUT_18,
			'|USERLASTVISIT|' => LAN_MAILOUT_178
		);

		foreach ($sc as $key => $val)
		{
			$text .= "<option value='" . $key . "'>" . $val . "</option>\n";
		}
		$text .= "
			</select></td></tr>	\n </table></div>
			</div>
		\n<!-- End of SC selector -->
		";

		return $text;
	}

	/**
	 * Return dropdown for arithmetic comparisons
	 *
	 * @param $name  string name of select structure
	 * @param $curval string current value
	 * @return string for display
	 */
	public function comparisonSelect($name, $curval = '')
	{

		$compVals = array(
			' ' => ' ',
			'<' => LAN_MAILOUT_175,
			'=' => LAN_MAILOUT_176,
			'>' => LAN_MAILOUT_177
		);
		$ret = "<select name='{$name}' class='tbox form-control'>\n";
		foreach ($compVals as $k => $v)
		{
			$selected = ($k == $curval) ? " selected='selected'" : '';
			$ret .= "<option value='" . $k . "' {$selected}>" . $v . "</option>\n";
		}
		$ret .= "</select>\n";

		return $ret;
	}

	/**
	 *    Show the generated template of a saved email
	 */
	public function showEmailTemplate($mailId)
	{

		$mes = e107::getMessage();
		$ns = e107::getRender();
		$frm = e107::getForm();


		$mailData = $this->retrieveEmail($mailId);

		if ($mailData === false)
		{
			$mes->addInfo(LAN_MAILOUT_79);
			$ns->tablerender(ADLAN_136 . SEP . LAN_MAILOUT_171, $mes->render() );
			exit;
		}

		$text = "
			<form action='" . e_SELF . "?mode=saved' id='email_show_template' method='post'>
			<fieldset id='email-show-template'>
			<table class='table adminlist'>
			<colgroup>
				<col class='col-label' />
				<col class='col-control' />
			</colgroup>
			<tbody>";

		$text .= $this->showMailDetail($mailData, 'template');
		$text .= '<tr><td>' . LAN_MAILOUT_172 . '</td><td>' . $this->statusToText($mailData['mail_content_status']) . "<input type='hidden' name='mailIDConf' value='".$mailId."' /></td></tr>";

		$text .= "</tbody></table>\n</fieldset>";

		$text .= "<div class='buttons-bar center'>
					" . $frm->admin_button('email_delete', LAN_MAILOUT_256, 'other') . " 
				</div>";

		$text .= "</form>";
		$ns->tablerender(ADLAN_136 . SEP . LAN_MAILOUT_255 . ' ' . $mailId, $text);
	}

	/**
	 * Show a screen to confirm deletion of an email
	 *
	 * @param $mailID - number of email
	 * @param $nextPage - 'mode' specification for page to return to following delete
	 * @return void for display
	 */

	 public function showDeleteConfirm($mailID, $nextPage = 'saved')
	 {
	 $mailData = $this->retrieveEmail($mailID);
	 $frm = e107::getForm();
	 $ns = e107::getRender();
	 $mes = e107::getMessage();

	 if ($mailData === FALSE)
	 {
	 $mes->addInfo(LAN_MAILOUT_79);
	 $ns-> tablerender(ADLAN_136.SEP.LAN_MAILOUT_171, $mes->render().$text);
	 exit;
	 }

	 $text .= "
	 <form
	action='".e_SELF.'?mode=maildeleteconfirm&amp;m='.$mailID.'&amp;savepage='.$nextPage."'
	id='email_delete' method='post'>
	 <fieldset id='email-delete'>
	 <table class='table adminlist'>
	 <colgroup>
	 <col class='col-label' />
	 <col class='col-control' />
	 </colgroup>

	 <tbody>";

	 $text .= $this->showMailDetail($mailData, 'basic');
	 $text .=
	'<tr><td>'.LAN_MAILOUT_172.'</td><td>'.$this->statusToText($mailData['mail_content_status'])."<input
	type='hidden' name='mailIDConf' value='{$mailID}' /></td></tr>";
	 if ($mailData['mail_content_status'] != MAIL_STATUS_SAVED)
	 {
	 $text .= '<tr><td>'.LAN_MAILOUT_173.'</td><td>'.($mailData['mail_togo_count'] +
	$mailData['mail_sent_count'] + $mailData['mail_fail_count']).'</td></tr>';
	 }

	 $text .= "</tbody></table>\n</fieldset>";

	 $text .= "<div class='buttons-bar center'>
	 ".$frm->admin_button('email_delete', LAN_DELETE, 'delete')."
	 ".$frm->admin_button('email_cancel', LAN_CANCEL, 'cancel')."
	 </div>
	 </form>";

	 $ns->tablerender(ADLAN_136.SEP.LAN_MAILOUT_171, $text);
	 }


	/**
	 * Generate the HTML to show a list of emails of a particular type, in tabular
	 * form
	 *
	 * @param $type - type of email to display (saved|sent|pending|held)
	 * @param $from - offset into table of candidates
	 * @param $amount - number to return
	 * @return text for display
	 */

	/**
	 * Generate a list of emails to send
	 * Returns various information to display in a confirmation screen
	 *
	 * The email and its recipients are stored in the DB with a tag of
	 * 'MAIL_STATUS_TEMP' if its a new email (no change if already on hold)
	 *
	 * @param array $mailData - Details of the email, selection criteria etc
	 * @param boolean $fromHold - FALSE if this is a 'new' email to send, TRUE if its
	 * already been put on hold (selects processing path)
	 * @return false|string for display
	 */
	public function sendEmailCircular($mailData, $fromHold = false)
	{

		$sql = e107::getDb();
		$mes = e107::getMessage();
		$frm = e107::getForm();

		if ($fromHold)
		{
			// Email data already generated
			$mailMainID = $mailData['mail_source_id'];
			if ($mailMainID == 0)
			{
				return false;
			}
			if (false === ($mailData = $this->retrieveEmail($mailMainID)))// Get the new data
			{
				return false;
			}
			$counters['add'] = $mailData['mail_togo_count'];
			// Set up the counters
			$counters['dups'] = 0;
		}
		else
		{

			$mailMainID = $mailData['mail_source_id'];

			$this->mailInitCounters($mailMainID); // Initialise counters for emails added		

			foreach ($this->mailHandlers as $key => $m)
			{
				// Get email addresses from each handler in turn. Do them one at a time, so that
				// all can use the $sql data object
				if ($m->mailerEnabled && isset($mailData['mail_selectors'][$key]))
				{

					$mailerCount = $m->selectInit($mailData['mail_selectors'][$key]); // Initialise

					if (!empty($mailerCount))
					{

						while ($row = $m->selectAdd()) // Get email addresses - add to list, strip duplicates
						{
							$result = $this->mailAddNoDup($mailMainID, $row, MAIL_STATUS_TEMP); // Add email addresses to the database ready for sending (the body is never saved // in the DB - it gets passed as a $_POST value)

							if ($result === false)
							{
								// Error
								e107::getMessage()->addDebug("Couldn't add receipients (" . __FILE__ . "  Line: " . __LINE__ . ")");
							}
						}
					}
					else
					{
						e107::getMessage()->addWarning($key . ": no matching recipients");
					}


					$m->select_close();
					// Close
					// Update the stats after each handler
					$this->mailUpdateCounters($mailMainID);
				}
			}

			$counters = $this->mailRetrieveCounters($mailMainID);
			//	$this->e107->admin_log->add('MAIL_02','ID: '.$mailMainID.'
			// '.$counters['add'].'[!br!]'.$_POST['email_from_name']."
			// &lt;".$_POST['email_from_email'],E_LOG_INFORMATIVE,'');
		}

		// We've got all the email addresses here - display a confirmation form
		// Include start/end dates for send
		//	$text = "<form action='".e_SELF.'?mode=marksend&amp;m='.$mailMainID."'
		// id='email_send' method='post'>";

		$text = "
			<form action='" . e_SELF . "' id='email_send' method='post'>
			<fieldset id='email-send'>
			<table class='table adminlist'>
			<colgroup>
				<col class='col-label' />
				<col class='col-control' />
			</colgroup>
			<tbody>";

		$text .= $this->showMailDetail($mailData, 'send');

		$text .= '<tr><td>' . LAN_MAILOUT_03 . '</td><td>'; // TO 

		// Add in core and any plugin selectors here
		foreach ($this->mailHandlers as $key => $m)
		{

			if ($m->mailerEnabled && ($contentArray = $m->showSelect(false, $mailData['mail_selectors'][$key])))
			{

				$text .= $m->mailerName . ':<ul>';
				foreach ($contentArray as $val)
				{
					$text .= "<li>" . $val['caption'] . " : " . $val['html'] . "</li>";
				}
				$text .= '</ul>';
			}
		}

		$text .= '</td></tr>';

		// Figures - number of emails to send, number of duplicates stripped

		$totalRecipients = !empty($mailData['mail_togo_count']) ? $mailData['mail_togo_count'] : $counters['add'];

		$text .= '<tr><td>' . LAN_MAILOUT_173 . '</td><td>' . $totalRecipients . "<input type='hidden' name='mailIDConf' value='{$mailMainID}' /></td></tr>";
		$text .= '<tr><td>' . LAN_MAILOUT_71 . '</td><td> ' . $counters['add'] . ' ' . LAN_MAILOUT_69 . ' ' . $counters['dups'] . ' ' . LAN_MAILOUT_70 . '</td></tr>';
		$text .= "</tbody></table>\n</fieldset>";

		$this->updateCounter($mailMainID, 'total', $counters['add']);

		$text .= $this->makeAdvancedOptions(true);
		// Show the table of advanced options

		$text .= "<div class='buttons-bar center'>";
		$text .= "<a href='" . e_SELF . "?mode=main&amp;action=sendnow&amp;id=" . $mailMainID . "&amp;e-token=" . defset('e_TOKEN') . "' class='btn btn-primary'>" . LAN_MAILOUT_158 . "</a>";

		//	$text .= $frm->admin_button('email_sendnow', "Send Now", 'primary');
		$text .= $frm->admin_button('email_send', LAN_MAILOUT_269);

		// $text .= "<input  type='submit' name='email_send' value=\"".LAN_SEND."\" />";

		if (!$fromHold)
		{
			$text .= $frm->admin_button('email_hold', LAN_HOLD, 'warning');
			$text .= $frm->admin_button('email_cancel', LAN_CANCEL, 'delete');
			// $text .= "&nbsp;<input  type='submit' name='email_hold' value=\"".LAN_HOLD."\"
			// />";
			// $text .= "&nbsp;<input  type='submit' name='email_cancel'
			// value=\"".LAN_CANCEL."\" />";
		}

		$text .= $frm->hidden('email_id', $mailMainID);

		$text .= "</div>
		</form>
		</div>";

		return $text;
		//	e107::getRender()->tablerender(ADLAN_136.SEP.LAN_MAILOUT_179, $mes->render().
		// $text);
	}// End of previewed email

	/**
	 *
	 */
	protected function makeAdvancedOptions($initHide = false)
	{

		// Separate table for advanced mailout options
		// mail_notify_complete field
		$text = "
			<legend>" . LAN_MAILOUT_242 . "</legend>
			<fieldset id='email-send-options'>
			<table class='table adminlist'>
			<colgroup>
				<col class='col-label' />
				<col class='col-control' />
			</colgroup>
			<tbody>";

		$text .= "<tr><td>" . LAN_MAILOUT_238 . "</td><td>" . $this->makeCalendar('mail_earliest_time', '', CORE_DATE_ORDER) . "</td></tr>";
		$text .= "<tr><td>" . LAN_MAILOUT_239 . "</td><td>" . $this->makeCalendar('mail_latest_time', '', CORE_DATE_ORDER) . "</td></tr>";
		// Can comment the two lines above, uncomment two lines below, and default
		// time/date is shown. May or may not be preferable
		//		$text .=
		// "<tr><td>".LAN_MAILOUT_238."</td><td>".$this->makeCalendar('mail_earliest_time',
		// time(), CORE_DATE_ORDER)."</td></tr>";
		//		$text .=
		// "<tr><td>".LAN_MAILOUT_239."</td><td>".$this->makeCalendar('mail_latest_time',
		// time()+86400, CORE_DATE_ORDER)."</td></tr>";
		$text .= "<tr><td>" . LAN_MAILOUT_240 . "</td><td><input type='checkbox' value='1' name='mail_notify_complete' /> " . LAN_MAILOUT_241 . "</td></tr>";
		$text .= "</tbody></table>\n</fieldset>";

		return $text;
	}

	/**
	 *
	 */
	public function makeCalendar($calName, $calVal = '', $dateOrder = 'dmy')
	{

		// Determine formatting strings this way, to give sensible default
		switch ($dateOrder)
		{
			case 'mdy':
				$dFormat = '%m/%d/%y';
				$tFormat = '%H:%M';
				break;
			case 'ymd':
				$dFormat = '%Y/%m/%d';
				$tFormat = ' %H:%M';
				break;
			case 'dmy':
			default:
				$dFormat = '%d/%m/%Y';
				$tFormat = ' %H:%M';
		}

		$options = array(
			'type'     => 'datetime',
			'format'   => $dFormat . " " . $tFormat,
			//	'timeformat' => $tFormat,
			'firstDay' => 1, // 0 = Sunday.
			'size'     => 12
		);
		//		$options['dateFormat'] 	= $dformat;
		//		$options['timeFormat'] 	= $tformat;

		return e107::getForm()->datepicker($calName, $calVal, $options);
	}


	/**
	 * Show recipients of an email
	 *
	 * @param $mailid - number of email
	 * @param $nextPage - 'mode' specification for page to return to following delete
	 * @return text for display
	 */


	/**
	 * Clean up mailout DB
	 * Dump array of results to admin log
	 *
	 * @return boolean TRUE if no errors, FALSE if errors
	 */
	public function dbTidy()
	{

		$noError = true;
		$results = array();
		$this->checkDB(2);
		// Make sure DB object created

		// First thing, delete temporary records from both tables
		if (($res = $this->db2->createQueryBuilder()->delete('mail_content')
			->where('mail_content_status', MAIL_STATUS_TEMP)->execute()) === false)
		{
			$results[] = 'Error ' . $this->db2->getLastErrorNumber() . ':' . $this->db2->getLastErrorText() . ' deleting temporary records from mail_content';
			$noError = false;
		}
		else
		{
			if ($res)
			{
				$results[] = str_replace(array(
					'[x]',
					'[y]'
				), array(
					$res,
					'mail_content'
				), LAN_MAILOUT_227);
			}
		}
		if (($res = $this->db2->createQueryBuilder()->delete('mail_recipients')
			->where('mail_status', MAIL_STATUS_TEMP)->execute()) === false)
		{
			$results[] = 'Error ' . $this->db2->getLastErrorNumber() . ':' . $this->db2->getLastErrorText() . ' deleting temporary records from mail_recipients';
			$noError = false;
		}
		else
		{
			if ($res)
			{
				$results[] = str_replace(array(
					'[x]',
					'[y]'
				), array(
					$res,
					'mail_recipients'
				), LAN_MAILOUT_227);
			}
		}

		// Now look for 'orphaned' recipient records
		if (($res = $this->db2->execute("DELETE `#mail_recipients` FROM `#mail_recipients`
					LEFT JOIN `#mail_content` ON `#mail_recipients`.`mail_detail_id` = `#mail_content`.`mail_source_id`
					WHERE `#mail_content`.`mail_source_id` IS NULL")) === false)
		{
			$results[] = 'Error ' . $this->db2->getLastErrorNumber() . ':' . $this->db2->getLastErrorText() . ' deleting orphaned records from mail_recipients';
			$noError = false;
		}
		elseif ($res)
		{
			if ($res)
			{
				$results[] = str_replace('[x]', $res, LAN_MAILOUT_226);
			}
		}

		// Scan content table for anomalies, out of time records
		if (($res = $this->db2->execute("SELECT * FROM `#mail_content`
					WHERE (`mail_content_status` > :statusFailed) AND (`mail_content_status` <= :statusMaxActive)
					AND ((`mail_togo_count`=0) OR ( (`mail_last_date` != 0) AND (`mail_last_date` < :now)))",
			array(
				'statusFailed'    => (int) MAIL_STATUS_FAILED,
				'statusMaxActive' => (int) MAIL_STATUS_MAX_ACTIVE,
				'now'             => time()
			))) === false)
		{
			$results[] = 'Error ' . $this->db2->getLastErrorNumber() . ':' . $this->db2->getLastErrorText() . ' checking bad status in mail_content';
			$noError = false;
		}
		else
		{
			$items = array();
			// Store record number of any content record that needs to be changed
			while ($row = $this->db2->fetch())
			{
				$items[] = $row['mail_source_id'];
				if ($row['mail_source_id'])
				{
					if (false == $this->cancelEmail($row['mail_source_id']))
					{
						$results[] = 'Error cancelling email ref: ' . $row['mail_source_id'];
					}
					else
					{
						$results[] = 'Email cancelled: ' . $row['mail_source_id'];
					}
				}
			}
			if (count($items))
			{
				$results[] = str_replace(array(
					'[x]',
					'[y]'
				), array(
					count($items),
					implode(', ', $items)
				), LAN_MAILOUT_228);
			}
		}

		//Finally - check for inconsistent recipient and content status records -
		// basically verify counts
		if (($res = $this->db2->execute("SELECT COUNT(mr.`mail_status`) AS mr_count, mr.`mail_status`,
					mc.`mail_source_id`, mc.`mail_togo_count`, mc.`mail_sent_count`, mc.`mail_fail_count`, mc.`mail_bounce_count`, mc.`mail_source_id` FROM `#mail_recipients` AS mr
					LEFT JOIN `#mail_content` AS mc ON mr.`mail_detail_id` = mc.`mail_source_id`
					WHERE mc.`mail_content_status` <= :statusMaxActive
					GROUP BY mr.`mail_status`, mc.`mail_source_id` ORDER BY mc.`mail_source_id`
					", array('statusMaxActive' => (int) MAIL_STATUS_MAX_ACTIVE))) === false)
		{
			$results[] = 'Error ' . $this->db2->getLastErrorNumber() . ':' . $this->db2->getLastErrorText() . ' assembling email counts';
			$noError = false;
		}
		else
		{
			$lastMail = 0;
			// May get several rows per mail
			$notLast = true;
			// This forces one more loop, so we can clean up for last record read
			$changeCount = 0;
			$saveRow = array();
			while (($row = $this->db2->fetch()) || $notLast)
			{
				if (($lastMail > 0 && $row === false) || ($lastMail != $row['mail_source_id']))
				{
					// Change of mail ID here - handle any accumulated info
					if ($lastMail > 0)
					{
						// Need to verify counts for mail just read
						$changes = array();
						foreach ($counters as $k => $v)
						{
							if ($saveRow[$k] != $v)
							{
								$changes[$k] = $v;
								// Assume the counters have got it right
							}
						}
						if (count($changes))
						{
							// *************** Update mail record here *********************
							$this->checkDB(1);
							// Field-typed array update -> per-column setTyped() so the
							// _FIELD_TYPES storage transforms stay byte-identical to the
							// legacy array CRUD. The legacy path ignored the (mis-keyed)
							// '_FIELDS' element and auto-merged getFieldDefs(), so the
							// field-type source here is the table's own map.
							$mailTypes = $this->db->getFieldTypes('mail_content');
							$qb = $this->db->createQueryBuilder()->update('mail_content');
							foreach ($changes as $changeCol => $changeVal)
							{
								$changeType = isset($mailTypes[$changeCol]) ? $mailTypes[$changeCol] : (isset($mailTypes['_DEFAULT']) ? $mailTypes['_DEFAULT'] : 'string');
								$qb->setTyped($changeCol, $changeVal, $changeType);
							}
							$qb->where('mail_source_id', (int) $lastMail)->execute();
							$line = "Count update for {$saveRow['mail_source_id']} - {$saveRow['mail_togo_count']}, {$saveRow['mail_sent_count']}, {$saveRow['mail_fail_count']}, {$saveRow['mail_bounce_count']} => ";
							$line .= implode(', ', $counters);
							$results[] = $line;
							$changeCount++;
							//echo $line.'<br />';
						}
					}

					// Now reset for current mail
					$lastMail = $row['mail_source_id'];
					$counters = array(
						'mail_togo_count'   => 0,
						'mail_sent_count'   => 0,
						'mail_fail_count'   => 0,
						'mail_bounce_count' => 0
					);
					$saveRow = $row;
				}
				if ($row === false)
				{
					$notLast = false;
				}
				// We get one record for each mail_status value for a given email - use them to
				// update counts
				if ($notLast)
				{
					switch ($row['mail_status'])
					{
						case MAIL_STATUS_SENT:
							// Mail sent. Email handler happy, but may have bounced (or may be yet to bounce)
							$counters['mail_sent_count'] += $row['mr_count'];
							break;
						case MAIL_STATUS_BOUNCED:
							$counters['mail_sent_count'] += $row['mr_count'];
							// It was sent, so increment that counter
							$counters['mail_bounce_count'] += $row['mr_count'];
							//...but bounced, so extra status
							break;
						case MAIL_STATUS_CANCELLED:
							// Cancelled email - treat as a failure
						case MAIL_STATUS_FAILED:
							$counters['mail_fail_count'] += $row['mr_count'];
							// Never sent at all
							break;
						case MAIL_STATUS_PARTIAL:
							// Shouldn't get this on individual emails - ignore if we do
							break;
						default:
							if (($row['mail_status'] >= MAIL_STATUS_PENDING) && ($row['mail_status'] <= MAIL_STATUS_MAX_ACTIVE))
							{
								$counters['mail_togo_count'] += $row['mr_count'];
								// Still in the queue
							}
					}
				}
			}
			if ($changeCount)
			{
				$results[] = str_replace('[x]', $changeCount, LAN_MAILOUT_237);
			}
		}

		e107::getLog()->add('MAIL_05', implode('[!br!]', $results), E_LOG_INFORMATIVE, '');

		return $noError;
	}

	/**
	 *    Get a list of all the available email templates, by name and variable name
	 *
	 * @param string $sel - currently (all|system|user) - selects template type
	 *
	 * @return array - key is the variable name of the template, value is the stored
	 * template name
	 */
	public function getEmailTemplateNames($sel = 'all')
	{

		$ret = array();

		$templates = e107::getCoreTemplate('email', false, 'front', false);

		foreach ($templates as $key => $layout)
		{
			if (vartrue($layout['name']))
			{
				$ret[$key] = $layout['name'];
			}

		}

		return $ret;
	}


	/**
	 * @param $pref
	 * @param $id
	 * @return string
	 */
	public static function mailerPrefsTable($pref, $id = 'mailer')
	{

		$frm = e107::getForm();

		$mailers = array('php' => 'php', 'smtp' => 'smtp', 'sendmail' => 'sendmail');

		$smtp_opts = explode(',', varset($pref['smtp_options'], ''));
		$smtpdisp = ($pref[$id] != 'smtp') ? "style='display:none;'" : '';

		$text = $frm->select($id, $mailers, $pref[$id]) . "
		<span class='field-help'>" . LAN_MAILOUT_116 . "</span>";

		$text .= "<div id='smtp' {$smtpdisp}>
		<table class='table table-bordered adminlist' style='margin-top:10px;width:auto;margin-right:auto;margin-left:0'>
		<colgroup>
			<col class='col-label' />
			<col class='col-control' />
		</colgroup>
		";


		$ports = array(25 => '25 (' . LAN_DEFAULT . ")", 26 => '26', 465 => '465 (SSL)', 587 => '587', 2465 => '2465', 2525 => '2525', 2587 => '2587');

		$text .= "
		<tr>
		<td>" . LAN_MAILOUT_87 . ":&nbsp;&nbsp;</td>
		<td>" . $frm->text('smtp_server', $pref['smtp_server'], 128, array('size' => 'xxlarge')) . "</td>
		</tr>

		<tr>
		<td>" . LAN_MAILOUT_88 . ":</td>
		<td style='width:50%;' >" . $frm->text('smtp_username', $pref['smtp_username'], 128, array('size' => 'xxlarge', 'placeholder' => "(" . LAN_OPTIONAL . ")")) . "</td>
		</tr>

		<tr>
		<td>" . LAN_MAILOUT_89 . ":</td>
		<td>" . $frm->password('smtp_password', self::smtpPasswordFieldValue(varset($pref['smtp_password'], '')), 128, array('size' => 'xxlarge', 'required' => false, 'pattern' => '.{4,}', 'placeholder' => "(" . LAN_OPTIONAL . ")", 'autocomplete' => 'new-password')) . "
		</td>
		</tr>

		<tr>
		<td>" . LAN_MAILOUT_261 . "</td>
		<td>" . $frm->select('smtp_port', $ports, $pref['smtp_port']) . "
		</td>
		</tr>

		<tr>
		<td>" . LAN_MAILOUT_90 . "</td><td>
		<select class='tbox form-control' name='smtp_options'>\n

		<option value=''>" . LAN_NONE . "</option>\n";
		$selected = (in_array('secure=SSL', $smtp_opts) ? " selected='selected'" : '');
		$text .= "<option value='smtp_ssl'{$selected}>" . LAN_MAILOUT_92 . "</option>\n";
		$selected = (in_array('secure=TLS', $smtp_opts) ? " selected='selected'" : '');
		$text .= "<option value='smtp_tls'{$selected}>" . LAN_MAILOUT_93 . "</option>\n";
		$selected = (in_array('pop3auth', $smtp_opts) ? " selected='selected'" : '');
		$text .= "<option value='smtp_pop3auth'{$selected}>" . LAN_MAILOUT_91 . "</option>\n";
		$text .= "</select></td></tr>";

		$text .= "<tr>
			<td><label for='smtp_keepalive'>" . LAN_MAILOUT_57 . "</label></td><td>\n";

		$text .= $frm->radio_switch('smtp_keepalive', varset($pref['smtp_keepalive'])) . "
			</td>
			</tr>";


		$text .= "<tr>
			<td><label for='smtp_useVERP'>" . LAN_MAILOUT_95 . "</label></td><td>" . $frm->radio_switch('smtp_useVERP', (in_array('useVERP', $smtp_opts))) . "
				</td>
			</tr>
			</table></div>";


		e107::js('footer-inline', "

			$('#" . $id . "').on('change', function() {

				var type = $(this).val();

				if(type == 'smtp')
				{
					$('#smtp').show('slow');
					$('#sendmail').hide('slow');
					return;
				}

				if(type =='sendmail')
				{
					$('#smtp').hide('slow');
					$('#sendmail').show('slow');
					return;
				}

				$('#smtp').hide('slow');
				$('#sendmail').hide('slow');


			});


		");


		return $text;


	}


	/**
	 * @param string $stored the SMTP password as the preferences hold it
	 * @return string the value the preferences form should render for it
	 */
	public static function smtpPasswordFieldValue($stored)
	{
		return ($stored === '' || $stored === null) ? '' : self::SMTP_PASSWORD_UNCHANGED;
	}


	/**
	 * @param mixed $submitted the smtp_password field as the preferences form returned it
	 * @return bool whether it came back exactly as it was rendered
	 */
	public static function smtpPasswordWasLeftAlone($submitted)
	{
		return is_string($submitted) && $submitted === self::SMTP_PASSWORD_UNCHANGED;
	}


}

