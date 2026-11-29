<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Security;

use Ibexa\Bundle\Core\DependencyInjection\Security\PolicyProvider\YamlPolicyProvider;

/**
 * Who may do what with the newsletter, as Ibexa policies of the module "masilia_newsletter": given by role in the admin.
 *
 * @internal
 */
final class NewsletterPolicyProvider extends YamlPolicyProvider
{
    /** @return list<string> */
    protected function getFiles(): array
    {
        return [__DIR__.'/../Resources/config/policies.yaml'];
    }
}
