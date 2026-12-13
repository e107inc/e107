<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 */
class download_shortcodesTest extends \Codeception\Test\Unit
{
	/** @var array<string, mixed> the core preferences a case changes, as they were before it */
	private $kept = array();

	protected function _before()
	{
		require_once(e_PLUGIN.'download/download_shortcodes.php');

		foreach(array('agree_flag', 'agree_text') as $name)
		{
			$this->kept[$name] = e107::getConfig()->get($name);
		}
	}

	protected function _after()
	{
		foreach($this->kept as $name => $value)
		{
			e107::getConfig()->set($name, $value);
		}
	}

	public function testTheConfirmationReadsAStoredAgreementTextAsWritten()
	{
		$text = 'Read the "terms" & say it\'s 1 < 2';
		e107::getConfig()->set('agree_flag', 1);
		e107::getConfig()->set('agree_text', e107::getParser()->toDB($text));

		$sc = new download_shortcodes();
		$sc->setVars(array('download_id' => 1, 'download_sef' => 'agreement', 'download_mirror' => '', 'download_mirror_type' => 0));
		$link = $sc->sc_download_view_link();

		$this->assertSame(1, preg_match('/ onclick=([\'"])return confirm\((.*?)\);\1/', $link, $call), $link);
		$this->assertSame($text, json_decode(html_entity_decode($call[2], ENT_QUOTES, 'UTF-8')));
	}
}
