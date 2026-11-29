<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The newsletter page of the admin: a shell that loads a React application, which reads and writes through the JSON API
 * (see AdminApiController). Seen with masilia_newsletter/view_subscribers; what it changes needs the other functions.
 *
 * @internal
 */
final class NewsletterController extends Controller
{
    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'view_subscribers'));
    }

    #[Route('/newsletter', name: 'masilia.ibexa_newsletter.list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('@ibexadesign/newsletter/list.html.twig');
    }
}
