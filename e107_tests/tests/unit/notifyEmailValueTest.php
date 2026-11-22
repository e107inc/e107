<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The address a Notify event mails is printed back into its own text box on Admin > Notify.
 */
class notifyEmailValueTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\HtmlAttributes;

	const STORED = 'x" autofocus onfocus="document.title=1';

	const PLAIN = 'notify@example.test';

	protected function _after()
	{
		putenv('QUERY_STRING');
	}

	public function testTheStoredAddressStaysInsideTheValueAttribute()
	{
		$page = $this->configPage(array(
			'user_signup_submitted' => array('class' => 'email', 'email' => self::STORED),
			'login'                 => array('class' => 'email', 'email' => self::PLAIN),
		));

		$box = $this->box($page, 'user_signup_submitted');
		self::assertNotSame('', $box, "the page drew no address box for the event:\n".$page);
		self::assertSame(array(), $this->handlerAttributes($box), 'the stored address became attributes of its box: '.$box);
		self::assertSame(array(self::STORED), $this->attributesOf($box, '//input/@value'), 'the box must show the stored address as it is');

		self::assertStringContainsString('value="'.self::PLAIN.'"', $this->box($page, 'login'), 'a plain address must print as before');
	}

	/**
	 * @param array $events event id => its stored notify settings
	 * @return string the Notify page
	 */
	private function configPage(array $events)
	{
		putenv('QUERY_STRING=mode=main&action=config');

		$seed = "\$_GET = array('mode' => 'main', 'action' => 'config'); ";
		$seed .= "e107::getUser()->setData(e107::user(1)); ";
		$seed .= "e107::getConfig('notify')->set('event', ".var_export($events, true)."); ";

		$page = $this->renderInBootedCli('e107_admin/notify.php', $seed, self::buffered());
		self::assertStringNotContainsString('Fatal error', $page, "the page died:\n".$page);

		return $page;
	}

	/**
	 * @param string $page
	 * @param string $event
	 * @return string the address box the page drew for the event, or '' when it drew none
	 */
	private function box($page, $event)
	{
		return preg_match("#<input [^\n]*id='event-".$event."-email'[^\n]*/>#", $page, $match) ? $match[0] : '';
	}
}
