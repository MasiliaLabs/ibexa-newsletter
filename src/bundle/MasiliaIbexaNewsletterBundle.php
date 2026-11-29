<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter;

use Ibexa\Bundle\Core\DependencyInjection\IbexaCoreExtension;
use Masilia\Bundle\IbexaNewsletter\Security\NewsletterPolicyProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/** The newsletter of an Ibexa site: the subscribers and their lists, the campaigns, their sending, and what runs them. */
final class MasiliaIbexaNewsletterBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $core = $container->getExtension('ibexa');
        if ($core instanceof IbexaCoreExtension) {
            $core->addPolicyProvider(new NewsletterPolicyProvider());
        }
    }
}
