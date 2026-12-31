<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Administration Area - Privacy
 *
 */

require_once(__DIR__.'/../class2.php');

use e107\Admin\Notices;
use e107\Outbound\Answer;
use e107\Outbound\Connectivity;
use e107\Outbound\Endpoints;
use e107\Outbound\Gate;
use e107\Outbound\SurveyOutage;
use e107\Outbound\Tier;
use e107\Outbound\UpdateCheck;

if(!getperms('1'))
{
	e107::redirect('admin');
	exit;
}

e107::coreLan('privacy', true);

class privacy_admin extends e_admin_dispatcher
{
	protected $modes = array(
		'main' => array(
			'controller' => 'privacy_admin_ui',
			'path'       => null,
			'ui'         => 'privacy_admin_form_ui',
			'uipath'     => null,
		),
	);

	protected $adminMenu = array(
		'main/prefs'    => array('caption' => LAN_SETTINGS, 'perm' => '1', 'icon' => 'fas-cogs'),
		'main/contacts' => array('caption' => LAN_PRIVACY_CONTACTS, 'perm' => '1', 'icon' => 'fas-list'),
	);

	protected $menuTitle = ADLAN_PRIVACY_PAGE;

	protected $adminMenuIcon = 'e-adminpass-24';
}

class privacy_admin_ui extends e_admin_ui
{
	protected $pluginTitle = ADLAN_PRIVACY_PAGE;

	protected $pluginName = 'core';

	protected $prefs = array(
		Tier::PREF => array(
			'title'      => LAN_PRIVACY_TIER,
			'help'       => LAN_PRIVACY_TIER_HELP,
			'type'       => 'method',
			'data'       => 'str',
			'validate'   => 'enum',
			'rule'       => Tier::OFFERED,
			'error'      => LAN_PRIVACY_TIER_REFUSED,
			'writeParms' => array('tiers' => Tier::OFFERED),
		),
	);

	/** @var array[] the fields the settings form shows and its save does not read, by endpoint id */
	private $shownOnly = array();

	/** @var int[] how each switch reads while nothing is stored for it, by preference */
	private $whenAbsent = array();

	/** @var Gate */
	private $gate;

	/** @var Connectivity */
	private $connectivity;

	/** @var string the name of the tier that was stored as the save in progress began */
	private $tierBeforeSave = '';

	public function init()
	{
		$this->gate = e107::getOutboundGate();
		$this->connectivity = new Connectivity($this->gate, e107::getDate(), e107::getParser());

		foreach($this->gate->catalogue() as $id => $row)
		{
			$switch = $row['switch'];

			if($switch === null)
			{
				continue;
			}

			$field = array('title' => $switch['label'], 'note' => $switch['purpose']);

			if($id === Endpoints::UPDATE_CHECK)
			{
				$this->shownOnly[$id] = $field + array('type' => 'method', 'method' => 'setInPreferences', 'data' => false);

				continue;
			}

			$this->prefs[$switch['pref']] = $field + array('type' => 'boolean', 'data' => 'int');
			$this->whenAbsent[$switch['pref']] = (int) $switch['default'];
		}

		$this->withdrawASettledOutageNotice();
	}

	public function PrefsPage()
	{
		$config = e107::getConfig();

		foreach($this->whenAbsent as $pref => $default)
		{
			if($config->get($pref) === null)
			{
				$this->prefs[$pref]['writeParms'] = array('default' => $default);
			}
		}

		foreach($this->shownOnly as $id => $field)
		{
			$this->prefs[$id] = $field + array('writeParms' => array('state' => $this->stateOf($id)));
		}

		return parent::PrefsPage()
			.$this->getUI()->surveyFacts(
				$this->gate->surveyFacts(),
				$this->gate->tier()->sendsSurvey() && !$this->gate->permitsUnprompted(Endpoints::UPDATE_CHECK)
			)
			.$this->getUI()->connectivity(
				$this->connectivity->lastSuccess(),
				$this->connectivity->lastAttempt(),
				$this->gate->permits(Endpoints::UPDATE_CHECK)
			);
	}

	/**
	 * The panel's Test Now: one update check, and how it went among the page's messages.
	 *
	 * @return void
	 */
	public function PrefsTestTrigger()
	{
		$answer = $this->probe();

		if($answer->refused())
		{
			e107::getMessage()->addWarning(ADLAN_PRIVACY_TIER_DARK_NO_CONTACT);
		}
		elseif(!$answer->succeeded())
		{
			e107::getMessage()->addWarning($this->failure(LAN_PRIVACY_CONNECTION_TEST_FAILED, $answer));
		}

		$this->withdrawASettledOutageNotice();
	}

	public function beforePrefsSave($new_data, $old_data)
	{
		$this->tierBeforeSave = $this->gate->tier()->name();

		return null;
	}

	public function afterPrefsSave()
	{
		$tier = $this->gate->tier();

		if($tier->permitsContact() && $tier->name() !== $this->tierBeforeSave)
		{
			$answer = $this->probe();

			if(!$answer->succeeded())
			{
				e107::getMessage()->addWarning($this->failure($this->connectivity->unanswered($answer->reason()) ? LAN_PRIVACY_CONNECTION_BLOCKED : LAN_PRIVACY_CONNECTION_TEST_FAILED, $answer));
			}
		}

		$this->withdrawASettledOutageNotice();

		return null;
	}

	/**
	 * Takes the admin home's notice of a Survey outage out of this session when there is no outage to report.
	 *
	 * @return void
	 */
	private function withdrawASettledOutageNotice()
	{
		$outage = new SurveyOutage($this->gate);

		if($outage->run() === null)
		{
			eHelper::clearSystemNotification(Notices::SURVEY_OUTAGE);
		}
	}

	public function ContactsPage()
	{
		$rows = $this->gate->catalogue();

		foreach(array_keys($rows) as $id)
		{
			$rows[$id]['state'] = $this->stateOf($id);
			$rows[$id]['last_attempt'] = $this->connectivity->lastAttemptAt($id);
		}

		return $this->getUI()->contacts($rows);
	}

	/**
	 * @return Answer how one update check went, asked of e107.org now whatever an earlier one saved; a success is put among the page's messages
	 */
	private function probe()
	{
		$check = new UpdateCheck($this->gate, e107::updateChannel());
		$answer = $check->ask();

		if($answer->succeeded())
		{
			e107::getMessage()->addSuccess(LAN_PRIVACY_CONNECTION_CONFIRMED);
		}

		return $answer;
	}

	/**
	 * @param string $sentence what the page says of the failure
	 * @param Answer $answer of the request that failed
	 * @return string the sentence, then why the request failed
	 */
	private function failure($sentence, Answer $answer)
	{
		return $sentence.' '.$this->connectivity->reason($answer->reason());
	}

	/**
	 * @param string $id an endpoint id
	 * @return string a STATE_ constant of {@see privacy_admin_form_ui}: whether e107 may contact the endpoint unprompted and, when it may not, whether its switch or the tier stops it
	 */
	private function stateOf($id)
	{
		if($this->gate->permitsUnprompted($id))
		{
			return privacy_admin_form_ui::STATE_ALLOWED;
		}

		return $this->gate->permits($id) ? privacy_admin_form_ui::STATE_SWITCHED_OFF : privacy_admin_form_ui::STATE_DARK;
	}
}

class privacy_admin_form_ui extends e_admin_form_ui
{
	const STATE_ALLOWED = 'allowed';
	const STATE_SWITCHED_OFF = 'switched_off';
	const STATE_DARK = 'dark';

	/**
	 * @param mixed $stored
	 * @param string $mode
	 * @param array $parms 'tiers' holds the names of the tiers to offer, comma separated
	 * @return string
	 */
	public function privacy_tier($stored, $mode, $parms)
	{
		$tier = new Tier($stored);
		$chosen = $tier->name();
		$text = '';

		foreach(explode(',', $parms['tiers']) as $name)
		{
			$key = 'LAN_PRIVACY_TIER_'.eShims::strtoupper($name);
			$option = $this->radio($parms['field'], $name, $chosen === $name, array('label' => '<strong>'.defset($key, $key).'</strong>'));

			$text .= '<p>'.$option.'<br />'.defset($key.'_HELP', $key.'_HELP').'</p>';
		}

		return $text;
	}

	/**
	 * @param mixed $value
	 * @param string $mode
	 * @param array $parms 'state' is where the switch set in Preferences leaves its endpoint, one of this class's STATE_ constants
	 * @return string
	 */
	public function setInPreferences($value, $mode, $parms)
	{
		return $this->state($parms['state']).' '.$this->whereTheUpdateCheckIsSet();
	}

	/**
	 * @return string the sentence that says where the core update check is switched on and off, linking there
	 */
	private function whereTheUpdateCheckIsSet()
	{
		$link = array("<a href='".e_ADMIN_ABS."prefs.php#nav-core-prefs-advanced'>", '</a>');

		return str_replace(array('[', ']'), $link, LAN_PRIVACY_SET_IN_PREFERENCES);
	}

	/**
	 * @param string[] $facts as {@see e107\Outbound\Gate::surveyFacts()} returns them
	 * @param bool $onlyWhenAsked whether to say that this site sends them only with an update check somebody asks for
	 * @return string
	 */
	public function surveyFacts(array $facts, $onlyWhenAsked)
	{
		$lines = array();

		foreach($facts as $name => $value)
		{
			$key = 'LAN_PRIVACY_SURVEY_'.eShims::strtoupper($name);

			$lines[] = array(defset($key, $key), $this->asElementContent($value));
		}

		return '
			<h4>'.LAN_PRIVACY_SURVEY.'</h4>
			<p>'.LAN_PRIVACY_SURVEY_INTRO.'</p>'
			.($onlyWhenAsked ? '<p>'.LAN_PRIVACY_SURVEY_ONLY_WHEN_ASKED.' '.$this->whereTheUpdateCheckIsSet().'</p>' : '')
			.$this->twoColumns('privacy-survey', $lines);
	}

	/**
	 * @param string|null $lastSuccess as {@see e107\Outbound\Connectivity::lastSuccess()} returns it
	 * @param array|null $lastAttempt as {@see e107\Outbound\Connectivity::lastAttempt()} returns it
	 * @param bool $offerTest whether to offer a test of the connection
	 * @return string
	 */
	public function connectivity($lastSuccess, $lastAttempt, $offerTest)
	{
		$test = $offerTest
			? $this->open('privacy-connectivity-test')
				.'<p>'.$this->admin_button('etrigger_test', 'test', 'submit', LAN_PRIVACY_CONNECTIVITY_TEST, array('class' => 'btn-default')).' '.LAN_PRIVACY_CONNECTIVITY_TEST_HELP.'</p>'
				.$this->close()
			: '';

		return '
			<h4>'.LAN_PRIVACY_CONNECTIVITY.'</h4>'
			.$this->twoColumns('privacy-connectivity', array(
				array(LAN_PRIVACY_CONNECTIVITY_LAST_SUCCESS, ($lastSuccess === null) ? LAN_PRIVACY_NONE_RECORDED : $lastSuccess),
				array(LAN_PRIVACY_LAST_ATTEMPT, (($lastAttempt === null) ? '' : $lastAttempt['request'].'<br />').$this->attempt($lastAttempt)),
			))
			.$test;
	}

	/**
	 * @param string $id the table's id
	 * @param array[] $lines each a label and what the line says of it, both as markup
	 * @return string
	 */
	private function twoColumns($id, array $lines)
	{
		$rows = '';

		foreach($lines as $line)
		{
			$rows .= '
					<tr>
						<td>'.$line[0].'</td>
						<td>'.$line[1].'</td>
					</tr>';
		}

		return "
			<table class='table adminform' id='".$id."'>
				<colgroup>
					<col class='col-label' />
					<col class='col-control' />
				</colgroup>
				<tbody>".$rows.'
				</tbody>
			</table>';
	}

	/**
	 * @param array[] $rows as {@see e107\Outbound\Gate::catalogue()} returns them, each with a 'state' added, one of this class's STATE_ constants, and a 'last_attempt', as {@see e107\Outbound\Connectivity::lastAttemptAt()} returns it
	 * @return string
	 */
	public function contacts(array $rows)
	{
		$text = '<p>'.LAN_PRIVACY_CONTACTS_INTRO."</p>
			<table class='table adminlist table-striped'>
				<colgroup>
					<col span='5' />
					<col style='width: 18%' />
				</colgroup>
				<thead>
					<tr>
						<th>".LAN_PRIVACY_CONTACTS_REQUEST.'</th>
						<th>'.LAN_PRIVACY_CONTACTS_ADDRESS.'</th>
						<th>'.LAN_PRIVACY_CONTACTS_SENDS.'</th>
						<th>'.LAN_PRIVACY_CONTACTS_TRIGGER.'</th>
						<th>'.LAN_STATUS.'</th>
						<th>'.LAN_PRIVACY_LAST_ATTEMPT.'</th>
					</tr>
				</thead>
				<tbody>';

		foreach($rows as $row)
		{
			$text .= '
					<tr>
						<td><strong>'.defset($row['label'], $row['label']).'</strong><br />'.defset($row['purpose'], $row['purpose']).'</td>
						<td>'.implode('<br />', array_map(array($this, 'asElementContent'), $row['addresses'])).'</td>
						<td>'.defset($row['sends'], $row['sends']).'</td>
						<td>'.defset($row['trigger'], $row['trigger']).'</td>
						<td>'.$this->state($row['state']).'</td>
						<td>'.$this->attempt($row['last_attempt']).'</td>
					</tr>';
		}

		return $text.'
				</tbody>
			</table>
			<br />
			<p>'.LAN_PRIVACY_NOT_GOVERNED.'</p>';
	}

	/**
	 * @param string $state one of this class's STATE_ constants
	 * @return string
	 */
	private function state($state)
	{
		$phrases = array(
			self::STATE_ALLOWED      => LAN_PRIVACY_STATE_ALLOWED,
			self::STATE_SWITCHED_OFF => LAN_PRIVACY_STATE_SWITCHED_OFF,
			self::STATE_DARK         => LAN_PRIVACY_STATE_DARK,
		);

		return $this->badge(($state === self::STATE_ALLOWED) ? 'label-success' : 'label-default', $phrases[$state]);
	}

	/**
	 * @param array|null $attempt as {@see e107\Outbound\Connectivity::lastAttemptAt()} returns it
	 * @return string
	 */
	private function attempt($attempt)
	{
		if($attempt === null)
		{
			return LAN_PRIVACY_NONE_RECORDED;
		}

		$outcome = $attempt['succeeded']
			? $this->badge('label-success', LAN_PRIVACY_ATTEMPT_SUCCEEDED)
			: $this->badge('label-warning', LAN_PRIVACY_ATTEMPT_FAILED).' '.$attempt['reason'];

		return $attempt['when'].'<br />'.$outcome;
	}

	/**
	 * @param string $class
	 * @param string $phrase
	 * @return string
	 */
	private function badge($class, $phrase)
	{
		return "<span class='label ".$class."'>".$phrase.'</span>';
	}
}

new privacy_admin();

require_once('auth.php');

e107::getAdminUI()->runPage();

require_once('footer.php');
