<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */


class user_modelActivatedEmailTest extends \Test\Unit
{
	const THEME_TEMPLATE_REGISTRY = 'core/e107/templates/email/ext';
	const USER_REGISTRY = 'core/e107/user/1';

	/** @var e_system_user */
	protected $user;

	/** @var array<string, mixed> */
	private $foundRegistry = array();

	protected function _before()
	{
		e107::coreLan('users', true);

		foreach(array(self::USER_REGISTRY, self::THEME_TEMPLATE_REGISTRY) as $id)
		{
			$this->foundRegistry[$id] = e107::getRegistry($id);
		}

		e107::setRegistry(self::USER_REGISTRY, null);
		$this->user = e107::getSystemUser(1, false);
	}

	protected function _after()
	{
		foreach($this->foundRegistry as $id => $value)
		{
			e107::setRegistry($id, $value);
		}
	}

	public function testActivatedMailMatchesTheMailUsersPageComposedBefore()
	{
		$subject = USRLAN_113.' '.SITENAME;
		$message = USRLAN_114." ".$this->user->getName().",\n\n".USRLAN_122." ".SITENAME.".\n\n".USRLAN_123."\n\n";
		$message .= str_replace("{SITEURL}", SITEURL, USRLAN_139);

		$before = $this->render('email', array('mail_subject' => $subject, 'mail_body' => nl2br($message)));
		$after = $this->render('activated', array('mail_subject' => $subject));

		self::assertSame($before, $after);
	}

	public function testActivatedMailFallsBackToCoreWhenTheThemeTemplateLacksIt()
	{
		$options = array('mail_subject' => USRLAN_113.' '.SITENAME);
		$core = $this->render('activated', $options);

		e107::setRegistry(self::THEME_TEMPLATE_REGISTRY, array(
			'default' => array('subject' => '{SUBJECT}', 'header' => '<div>', 'body' => '{BODY}', 'footer' => '</div>'),
		));

		self::assertSame($core, $this->render('activated', $options));
	}

	/**
	 * @param string $type
	 * @param array  $options
	 * @return array the subject and body the mailer would send
	 */
	private function render($type, $options)
	{
		$eml = $this->user->renderEmail($type, array_merge($options, $this->user->getData()));
		self::assertNotEmpty($eml, 'renderEmail() returned no mail of type '.$type);

		$mailer = new e107Email();
		$mailer->preview($eml);

		return array('subject' => $mailer->Subject, 'body' => $mailer->Body);
	}
}
