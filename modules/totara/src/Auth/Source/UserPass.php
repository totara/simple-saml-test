<?php

namespace SimpleSAML\Module\totara\Auth\Source;

use SimpleSAML\Module\exampleauth\Auth\Source\UserPass as ExampleUserPass;
use SimpleSAML\Module\totara\RequestSignature;

/**
 * exampleauth:UserPass that also records the AuthnRequest's signature
 * algorithm before showing the login page, while the SSO request is still the
 * current request. See \SimpleSAML\Module\totara\RequestSignature.
 */
class UserPass extends ExampleUserPass
{
    /**
     * @param array $state
     * @return void
     */
    public function authenticate(array &$state): void {
        RequestSignature::record($state);
        parent::authenticate($state);
    }
}
