<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An admin page over adminUiEditorFieldTest's table and preferences: two editor fields declared in the opposite order of the tabs that draw them, a field whose own method draws an editor area, an editor preference, one that holds a text per language, and one whose languages are stored as one JSON string; the mode defaulted gives the intro a default, the modes unset and false declare no array of preferences, the mode languages adds a text field that holds a text per language, stored as one JSON string, the mode ruled adds a preference that may not be empty, the mode drawn draws the preference form in the page's own form class, with that preference too, the mode later stores a preference of the page's own once the save is over, the mode unstored adds an editor field declared 'data' => false, whose text the page loads and saves itself; the test loads it in a booted child, which has already loaded class2.php
 */
class AdminUiEditorFieldFixtureDispatcher extends e_admin_dispatcher
{
	protected $modes = array(
		'main' => array(
			'controller' => 'AdminUiEditorFieldFixtureUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
		'defaulted' => array(
			'controller' => 'AdminUiEditorFieldFixtureDefaultedUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
		'unset' => array(
			'controller' => 'AdminUiEditorFieldFixtureUnsetPrefsUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
		'false' => array(
			'controller' => 'AdminUiEditorFieldFixtureFalsePrefsUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
		'languages' => array(
			'controller' => 'AdminUiEditorFieldFixtureLanguagesUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
		'ruled' => array(
			'controller' => 'AdminUiEditorFieldFixtureRuledPrefsUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
		'drawn' => array(
			'controller' => 'AdminUiEditorFieldFixtureRuledPrefsUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureDrawnFormUi',
			'uipath'     => null,
		),
		'later' => array(
			'controller' => 'AdminUiEditorFieldFixtureLaterSaveUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
		'unstored' => array(
			'controller' => 'AdminUiEditorFieldFixtureUnstoredUi',
			'path'       => null,
			'ui'         => 'AdminUiEditorFieldFixtureFormUi',
			'uipath'     => null,
		),
	);

	protected $adminMenu = array(
		'main/list'  => array('caption' => 'List', 'perm' => '0'),
		'main/prefs' => array('caption' => 'Preferences', 'perm' => '0'),
	);
}

class AdminUiEditorFieldFixtureUi extends e_admin_ui
{
	protected $pluginTitle = 'adminUiEditorFieldTest';
	protected $pluginName = 'core';
	protected $table = 'admin_ui_editor_field';
	protected $pid = 'ef_id';
	protected $tabs = array('First', 'Second');

	protected $fields = array(
		'checkboxes' => array('title' => '', 'type' => null, 'forced' => true),
		'ef_id'      => array('title' => 'ID', 'type' => 'number', 'data' => 'int', 'readonly' => true),
		'ef_title'   => array('title' => 'Title', 'type' => 'text', 'data' => 'str', 'validate' => true, 'tab' => 0, 'keepsUntouched' => 'its own'),
		'ef_body'    => array('title' => 'Body', 'type' => 'bbarea', 'data' => 'str', 'tab' => 1),
		'ef_intro'   => array('title' => 'Intro', 'type' => 'bbarea', 'data' => 'str', 'tab' => 0),
		'ef_extra'   => array('title' => 'Extra', 'type' => 'method', 'data' => 'str', 'tab' => 1),
		'options'    => array('title' => 'Options', 'type' => null, 'forced' => true),
	);

	protected $prefs = array(
		'k4w2_ef_note'  => array('title' => 'Note', 'type' => 'bbarea', 'data' => 'str'),
		'k4w2_ef_notes' => array('title' => 'Notes', 'type' => 'bbarea', 'data' => 'str', 'multilan' => true),
		'k4w2_ef_packed' => array('title' => 'Packed', 'type' => 'bbarea', 'data' => 'json', 'multilan' => true),
	);

	/** What {@see AdminUiEditorFieldFixtureUi::beforeUpdate()} writes over the body of a record whose title is posted as "hooked". */
	const HOOKED = '[html]<p>The hook wrote <font color=&quot;#00ff00&quot;>this</font>.</p>[/html]';

	/**
	 * @param array $new_data
	 * @param array $old_data
	 * @param int   $id
	 * @return array what was posted, the body replaced where the title says so; the keys it was handed are written into the page
	 */
	public function beforeUpdate($new_data, $old_data, $id)
	{
		echo '<!-- beforeUpdate was handed '.implode(' ', array_keys($new_data)).' -->';

		if($new_data['ef_title'] === 'hooked')
		{
			$new_data['ef_body'] = self::HOOKED;
		}

		return $new_data;
	}

	/**
	 * Writes the keys it was handed into the page, and where k4w2_hold is posted gives the preference object the posted notes before the save reaches them.
	 *
	 * @param array $new_data
	 * @param array $old_data
	 * @return void
	 */
	public function beforePrefsSave($new_data, $old_data)
	{
		echo '<!-- beforePrefsSave was handed '.implode(' ', array_keys($new_data)).' -->';

		if(!empty($new_data['k4w2_hold']))
		{
			$this->getConfig()->setPostedData('k4w2_ef_notes', $new_data['k4w2_ef_notes']);
		}
	}

	/**
	 * Writes the keys the post holds once a record is saved into the page.
	 *
	 * @param array $new_data
	 * @param array $old_data
	 * @param int   $id
	 * @return void
	 */
	public function afterUpdate($new_data, $old_data, $id)
	{
		echo '<!-- afterUpdate found the post holding '.implode(' ', array_keys($_POST)).' -->';
	}

	/**
	 * Writes the keys the post holds once the preferences are saved into the page.
	 *
	 * @return void
	 */
	public function afterPrefsSave()
	{
		echo '<!-- afterPrefsSave found the post holding '.implode(' ', array_keys($_POST)).' -->';
	}
}

class AdminUiEditorFieldFixtureDefaultedUi extends AdminUiEditorFieldFixtureUi
{
	const DEFAULT_INTRO = '[html]<p>The intro, <font color=&quot;#ff0000&quot;>by default</font>.</p>[/html]';

	/**
	 * @return void
	 */
	public function init()
	{
		$this->fields['ef_intro']['writeParms'] = array('default' => self::DEFAULT_INTRO);
	}
}

class AdminUiEditorFieldFixtureUnsetPrefsUi extends AdminUiEditorFieldFixtureUi
{
	protected $prefs;
}

class AdminUiEditorFieldFixtureFalsePrefsUi extends AdminUiEditorFieldFixtureUi
{
	protected $prefs = false;
}

class AdminUiEditorFieldFixtureLanguagesUi extends AdminUiEditorFieldFixtureUi
{
	/**
	 * @return void
	 */
	public function init()
	{
		$this->fields['ef_extra'] = array('title' => 'Extra', 'type' => 'text', 'data' => 'json', 'multilan' => true, 'tab' => 0);
	}
}

class AdminUiEditorFieldFixtureRuledPrefsUi extends AdminUiEditorFieldFixtureUi
{
	/**
	 * @return void
	 */
	public function init()
	{
		$this->prefs['k4w2_ruled'] = array('title' => 'Ruled', 'type' => 'text', 'data' => 'str', 'validate' => true);
	}
}

class AdminUiEditorFieldFixtureLaterSaveUi extends AdminUiEditorFieldFixtureUi
{
	/** What the page stores itself, once the core table is unlocked. */
	const OWN = 'the page\'s own';

	/**
	 * @return void
	 */
	public function afterPrefsSave()
	{
		parent::afterPrefsSave();

		$this->storeOwn('hook');
	}

	/**
	 * @return string
	 */
	public function PrefsPage()
	{
		$this->storeOwn('page');

		return parent::PrefsPage();
	}

	/**
	 * @param string $when stores the page's own preference where this is posted as k4w2_later
	 * @return void
	 */
	private function storeOwn($when)
	{
		if($this->getPosted('k4w2_later') === $when)
		{
			\Test\CoreTableLock::release();
			$this->getConfig()->set('k4w2_own', self::OWN)->save();
		}
	}
}

class AdminUiEditorFieldFixtureUnstoredUi extends AdminUiEditorFieldFixtureUi
{
	/** What the page keeps for the aside itself, outside the table. */
	const ASIDE = '[html]<p>The aside, <font color=&quot;#0000ff&quot;>kept by the page</font>.</p>[/html]';

	/**
	 * @return void
	 */
	public function init()
	{
		$this->fields['ef_aside'] = array('title' => 'Aside', 'type' => 'bbarea', 'data' => false, 'tab' => 0);
	}

	/**
	 * @return void
	 */
	public function EditObserver()
	{
		parent::EditObserver();

		$this->getModel()->set('ef_aside', self::ASIDE);
	}

	/**
	 * @param array $new_data
	 * @param array $old_data
	 * @param int   $id
	 * @return array what {@see AdminUiEditorFieldFixtureUi::beforeUpdate()} returns; the aside it was handed is written into the page, base64-encoded
	 */
	public function beforeUpdate($new_data, $old_data, $id)
	{
		echo '<!-- the aside was handed as '.base64_encode((string) $new_data['ef_aside']).' -->';

		return parent::beforeUpdate($new_data, $old_data, $id);
	}
}

class AdminUiEditorFieldFixtureFormUi extends e_admin_form_ui
{
	/**
	 * @param string $curVal
	 * @param string $mode
	 * @return string an editor area the page names to nobody
	 */
	public function ef_extra($curVal, $mode)
	{
		return ($mode === 'write') ? $this->bbarea('ef_extra', $this->asElementContent($curVal)) : $curVal;
	}

	/**
	 * @param string $label
	 * @param string $control
	 * @param array  $att
	 * @return string the row, followed by a comment that tells what a field that is no editor field carries under keepsUntouched
	 */
	public function renderCreateFieldRow($label, $control, $att = array())
	{
		$row = parent::renderCreateFieldRow($label, $control, $att);

		return ($att['type'] === 'bbarea' || !array_key_exists('keepsUntouched', $att)) ? $row : $row.'<!-- '.$att['type'].' carries '.var_export($att['keepsUntouched'], true).' -->';
	}
}

class AdminUiEditorFieldFixtureDrawnFormUi extends AdminUiEditorFieldFixtureFormUi
{
	/**
	 * @return string the preference form, drawn from the preference object itself
	 */
	public function getSettings()
	{
		$controller = $this->getController();
		$settings = array(
			'legend'   => 'Settings',
			'fields'   => $controller->getPrefs(),
			'triggers' => array('save' => array('Save', 'update')),
		);

		return $this->renderCreateForm(array(array('id' => $this->getElementId(), 'tabs' => false, 'fieldsets' => array('settings' => $settings))), array($controller->getConfig()));
	}
}

new AdminUiEditorFieldFixtureDispatcher();

require_once(e_ADMIN.'auth.php');
e107::getAdminUI()->runPage();
require_once(e_ADMIN.'footer.php');
