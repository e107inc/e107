<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The deprecated form class puts a text or password box's value into its quoted attribute as a value, not as markup.
 */
class formLegacyInputValueTest extends \Codeception\Test\Unit
{
	/** @var form */
	private $frm;

	protected function _before()
	{
		require_once(e_HANDLER.'form_handler.php');
		$this->frm = new form;
	}

	public function testATextBoxValueStaysInsideItsAttribute()
	{
		$html = $this->frm->form_text('otherdb_server', 35, "db' autofocus='x\"><b>", 120);

		self::assertSame("\n<input class='tbox form-control' type='text'  id='otherdb_server' name='otherdb_server' value='db&#039; autofocus=&#039;x&quot;&gt;&lt;b&gt;' size='35' maxlength='120' />", $html);
	}

	public function testAPasswordBoxValueStaysInsideItsAttribute()
	{
		$html = $this->frm->form_password('otherdb_password', 35, "p'w", 120);

		self::assertSame("\n<input class='tbox form-control' type='password'  id='otherdb_password' name='otherdb_password' value='p&#039;w' size='35' maxlength='120' />", $html);
	}

	public function testAPlainValueKeepsItsBytes()
	{
		$html = $this->frm->form_text('otherdb_server', 35, 'db.e107help.test', 120);

		self::assertSame("\n<input class='tbox form-control' type='text'  id='otherdb_server' name='otherdb_server' value='db.e107help.test' size='35' maxlength='120' />", $html);
	}

	public function testAValueAlreadyEncodedIsNotEncodedAgain()
	{
		$html = $this->frm->form_text('ldap_basedn', 35, 'o=A &amp; B', 120);

		self::assertSame("\n<input class='tbox form-control' type='text'  id='ldap_basedn' name='ldap_basedn' value='o=A &amp; B' size='35' maxlength='120' />", $html);
	}
}
