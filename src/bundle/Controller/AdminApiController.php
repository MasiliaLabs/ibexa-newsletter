<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\CsvExporter;
use Masilia\IbexaNewsletter\Admin\CsvImporter;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use Masilia\IbexaNewsletter\Admin\SubscriberAdmin;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Stats\Dashboard;
use Masilia\IbexaNewsletter\Subscription\SubscriberFilter;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the pages of the newsletter in the admin ask for, as JSON: the subscribers (search, change, export, import) and the lists. Seen
 * with masilia_newsletter/view_subscribers, changed with manage_subscribers, taken out as a file with export_subscribers. A write
 * carries the CSRF token of the page in the X-CSRF-Token header (see CsrfTokenSubscriber).
 *
 * @internal
 */
#[Route('/api/masilia/newsletter')]
final class AdminApiController extends Controller
{
    use JsonApi;

    public const string ROUTE_PREFIX = 'masilia.ibexa_newsletter.api.';

    public function __construct(
        private readonly SubscriberAdmin $subscribers,
        private readonly ListAdmin $lists,
        private readonly CsvImporter $importer,
        private readonly CsvExporter $exporter,
        private readonly Dashboard $dashboard,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'view_subscribers'));
    }

    #[Route('/lists', name: self::ROUTE_PREFIX.'lists', methods: ['GET'])]
    public function lists(): JsonResponse
    {
        return new JsonResponse([
            'canManage' => $this->isGranted(new Attribute('masilia_newsletter', 'manage_subscribers')),
            'canExport' => $this->isGranted(new Attribute('masilia_newsletter', 'export_subscribers')),
            'canSend' => $this->isGranted(new Attribute('masilia_newsletter', 'send')),
            'items' => $this->lists->all(),
            'sites' => $this->lists->catalog(),
        ]);
    }

    #[Route('/lists', name: self::ROUTE_PREFIX.'list_create', methods: ['POST'])]
    public function createList(Request $request): JsonResponse
    {
        return $this->guarded(function () use ($request): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));
            $body = self::body($request);
            $list = $this->lists->create(self::text($body, 'identifier'), self::text($body, 'name'), self::nullableText($body, 'description'));

            return new JsonResponse(['identifier' => $list->getIdentifier(), 'name' => $list->getName(), 'description' => $list->getDescription()], Response::HTTP_CREATED);
        });
    }

    #[Route('/lists/{identifier}', name: self::ROUTE_PREFIX.'list_update', requirements: ['identifier' => '[a-z0-9_-]+'], methods: ['PATCH'])]
    public function updateList(Request $request, string $identifier): JsonResponse
    {
        return $this->guarded(function () use ($request, $identifier): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));
            $body = self::body($request);
            $list = $this->lists->update($identifier, self::text($body, 'name'), self::nullableText($body, 'description'));

            return new JsonResponse(['identifier' => $list->getIdentifier(), 'name' => $list->getName(), 'description' => $list->getDescription()]);
        });
    }

    /** The sites (siteaccesses) a list belongs to: exactly the ones given; each leaves the list it had. */
    #[Route('/lists/{identifier}/sites', name: self::ROUTE_PREFIX.'list_sites', requirements: ['identifier' => '[a-z0-9_-]+'], methods: ['PUT'])]
    public function linkSites(Request $request, string $identifier): JsonResponse
    {
        return $this->guarded(function () use ($request, $identifier): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));
            $sites = self::body($request)['siteaccesses'] ?? null;
            if (!is_array($sites)) {
                throw AdminError::invalid('Give the siteaccesses of the list.', [['path' => 'siteaccesses', 'message' => 'A list of siteaccess names.']]);
            }

            return new JsonResponse(['identifier' => $identifier, 'siteaccesses' => $this->lists->linkSites($identifier, array_values(array_filter($sites, is_string(...))))]);
        });
    }

    #[Route('/lists/{identifier}', name: self::ROUTE_PREFIX.'list_delete', requirements: ['identifier' => '[a-z0-9_-]+'], methods: ['DELETE'])]
    public function deleteList(string $identifier): JsonResponse
    {
        return $this->guarded(function () use ($identifier): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));
            $this->lists->delete($identifier);

            return new JsonResponse(null, Response::HTTP_NO_CONTENT);
        });
    }

    /** How a list grows over the last days (30 by default, 365 at most): who subscribed and who left, day by day. */
    #[Route('/lists/{identifier}/stats', name: self::ROUTE_PREFIX.'list_stats', requirements: ['identifier' => '[a-z0-9_-]+'], methods: ['GET'])]
    public function listStats(Request $request, string $identifier): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->dashboard->list($identifier, $request->query->getInt('days', 30))));
    }

    #[Route('/subscribers', name: self::ROUTE_PREFIX.'subscribers', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        return $this->guarded(function () use ($request): JsonResponse {
            $page = $this->subscribers->search($this->filter($request), $request->query->getInt('page', 1), $request->query->getInt('limit', 25));

            return new JsonResponse([
                'items' => array_map(self::row(...), $page->items),
                'total' => $page->total,
                'page' => $page->page,
                'pages' => $page->pages(),
                'limit' => $page->limit,
            ]);
        });
    }

    #[Route('/subscribers/export', name: self::ROUTE_PREFIX.'export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        return $this->guarded(function () use ($request): Response {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'export_subscribers'));
            $filter = $this->filter($request);
            $response = new StreamedResponse(function () use ($filter): void {
                foreach ($this->exporter->lines($this->subscribers->export($filter)) as $line) {
                    echo $line;
                }
            });
            $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
            $response->headers->set('Content-Disposition', 'attachment; filename="subscribers-'.gmdate('Y-m-d').'.csv"');
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        });
    }

    /** Reads a CSV (`preview`: nothing is kept) or imports it. */
    #[Route('/subscribers/import', name: self::ROUTE_PREFIX.'import', methods: ['POST'])]
    public function import(Request $request): JsonResponse
    {
        return $this->guarded(function () use ($request): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));
            $body = self::body($request);
            $csv = self::text($body, 'csv');
            $list = self::text($body, 'list');
            $this->subscribers->guard($list, 'manage_subscribers');
            $report = ($body['preview'] ?? true) === false
                ? $this->importer->import($csv, $list, ($body['attested'] ?? false) === true)
                : $this->importer->preview($csv, $list);

            return new JsonResponse($report->toArray());
        });
    }

    /** The right of access: everything that is kept about a person, as a file to give to them. */
    #[Route('/subscribers/{id}/data', name: self::ROUTE_PREFIX.'data', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function data(int $id): Response
    {
        return $this->guarded(function () use ($id): Response {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'export_subscribers'));
            $response = new JsonResponse($this->subscribers->data($id), Response::HTTP_OK, [], false);
            $response->setEncodingOptions(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $response->headers->set('Content-Disposition', 'attachment; filename="subscriber-'.$id.'.json"');
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        });
    }

    #[Route('/subscribers/{id}', name: self::ROUTE_PREFIX.'update', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function update(Request $request, int $id): JsonResponse
    {
        return $this->guarded(function () use ($request, $id): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));
            $body = self::body($request);
            $subscriber = $this->subscribers->get($id, 'manage_subscribers');
            if (array_key_exists('name', $body)) {
                $subscriber = $this->subscribers->rename($id, self::nullableText($body, 'name'));
            }
            if (array_key_exists('list', $body)) {
                $subscriber = $this->subscribers->moveToList($id, self::text($body, 'list'));
            }

            return new JsonResponse(self::row($subscriber));
        });
    }

    #[Route('/subscribers/{id}/confirmation', name: self::ROUTE_PREFIX.'resend', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resendConfirmation(int $id): JsonResponse
    {
        return $this->guarded(function () use ($id): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));

            return new JsonResponse(self::row($this->subscribers->resendConfirmation($id)));
        });
    }

    #[Route('/subscribers/{id}', name: self::ROUTE_PREFIX.'delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        return $this->guarded(function () use ($id): JsonResponse {
            $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'manage_subscribers'));
            $this->subscribers->delete($id);

            return new JsonResponse(null, Response::HTTP_NO_CONTENT);
        });
    }

    private function filter(Request $request): SubscriberFilter
    {
        $status = $request->query->getString('status');
        $parsed = $status === '' ? null : SubscriberStatus::tryFrom($status);
        if ($status !== '' && $parsed === null) {
            throw AdminError::invalid(sprintf('"%s" is not a status.', $status), [['path' => 'status', 'message' => 'pending, confirmed, unsubscribed or rejected']]);
        }

        $list = $request->query->getString('list');
        $query = $request->query->getString('q');

        $site = $request->query->getString('site');

        return new SubscriberFilter($list === '' ? null : $list, $parsed, $query === '' ? null : $query, null, $site === '' ? null : $this->lists->listsOfSite($site));
    }

    /** @return array{id: int, email: string, name: ?string, list: string, status: string, source: string, createdAt: string, unsubscribedAt: ?string} */
    private static function row(Subscriber $subscriber): array
    {
        return [
            'id' => (int) $subscriber->getId(),
            'email' => $subscriber->getEmail(),
            'name' => $subscriber->getName(),
            'list' => $subscriber->getListId(),
            'status' => $subscriber->getStatus()->value,
            'source' => $subscriber->getSource(),
            'createdAt' => $subscriber->getCreatedAt()->format(DATE_ATOM),
            'unsubscribedAt' => $subscriber->getUnsubscribedAt()?->format(DATE_ATOM),
        ];
    }
}
