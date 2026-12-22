<?php

namespace Test;

use e107;

/**
 * Saves the settings of an alt_auth method as its page does.
 */
trait AltAuthSettings
{
	/**
	 * @param string $method e.g. 'ldap'
	 * @param array $settings value by setting name
	 */
	private function saveSettings($method, array $settings)
	{
		foreach($settings as $name => $value)
		{
			self::assertNotFalse(e107::getDb()->createQueryBuilder()->insert('alt_auth')
				->values(array('auth_type' => $method, 'auth_parmname' => $name, 'auth_parmval' => base64_encode(base64_encode($value))))->execute());
		}
	}
}
