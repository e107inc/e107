<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The edit pencil on a download page is shown to whoever may open the page behind it.
 */
class download_adminEditLinkTest extends \Test\Unit
{
	public function testTheEditLinkFollowsTheDownloadPluginsPermission()
	{
		$permission = 'P'.e107::getDb()->createQueryBuilder()->select('plugin_id')->from('plugin')->where('plugin_path', 'download')->fetchOne().'.';

		self::assertStringContainsString('download/admin_download.php?action=edit&id=7', $this->pencilFor($permission));
		self::assertSame('', $this->pencilFor('4.'));
	}

	/**
	 * @param string $permissions user_perms
	 * @return string what {DOWNLOAD_ADMIN_EDIT} prints for an administrator holding them
	 */
	private function pencilFor($permissions)
	{
		list($constants, $seed) = $this->bootedAdminHolding($permissions);

		list($output,) = $this->runInBootedCliDefining($constants, $seed."require_once(e_PLUGIN.'download/download_shortcodes.php'); \$sc = new download_shortcodes; \$sc->setVars(array('download_id' => 7)); echo 'PENCIL:'.json_encode(\$sc->sc_download_admin_edit()).PHP_EOL; ");

		return self::reportedAfter($output, 'PENCIL:', 'the child');
	}
}
