<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\IbexaNewsletter\Admin\CampaignAdmin;
use Masilia\IbexaNewsletter\Admin\CsvExporter;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Stats\Dashboard;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the campaigns tab of the newsletter page asks for, as JSON: the campaigns, their editing, preview, test, schedule, sending and
 * report. Everything here needs masilia_newsletter/send (it writes to people). A write carries the CSRF token of the page in the
 * X-CSRF-Token header (see CsrfTokenSubscriber).
 *
 * @internal
 */
#[Route('/api/masilia/newsletter/campaigns')]
final class CampaignApiController extends Controller
{
    use JsonApi;

    public const string ROUTE_PREFIX = 'masilia.ibexa_newsletter.api.campaigns.';

    public function __construct(
        private readonly CampaignAdmin $campaigns,
        private readonly Dashboard $dashboard,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_newsletter', 'send'));
    }

    #[Route('', name: self::ROUTE_PREFIX.'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse([
            'siteaccesses' => $this->campaigns->siteAccessNames(),
            'defaultTemplate' => Campaign::DEFAULT_TEMPLATE,
            'items' => array_map($this->campaigns->view(...), $this->campaigns->all()),
        ]);
    }

    #[Route('', name: self::ROUTE_PREFIX.'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->campaigns->view($this->campaigns->create(self::body($request))), Response::HTTP_CREATED));
    }

    #[Route('/{id}', name: self::ROUTE_PREFIX.'get', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function get(int $id): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->campaigns->view($this->campaigns->get($id)) + ['report' => $this->campaigns->report($id)]));
    }

    #[Route('/{id}', name: self::ROUTE_PREFIX.'update', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function update(Request $request, int $id): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->campaigns->view($this->campaigns->update($id, self::body($request)))));
    }

    #[Route('/{id}', name: self::ROUTE_PREFIX.'delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        return $this->guarded(function () use ($id): JsonResponse {
            $this->campaigns->delete($id);

            return new JsonResponse(null, Response::HTTP_NO_CONTENT);
        });
    }

    /** The numbers of a campaign: mails, bounces, complaints, who left, and (when it was measured) openings and clicks. */
    #[Route('/{id}/stats', name: self::ROUTE_PREFIX.'stats', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function stats(int $id): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->dashboard->campaign($id)));
    }

    #[Route('/{id}/stats.csv', name: self::ROUTE_PREFIX.'stats_csv', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function statsCsv(int $id): Response
    {
        return $this->guarded(function () use ($id): Response {
            $csv = CsvExporter::line(['metric', 'value']);
            foreach ($this->dashboard->campaignRows($id) as $row) {
                $csv .= CsvExporter::line($row);
            }

            return new Response($csv, Response::HTTP_OK, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="campaign-'.$id.'-stats.csv"',
                'Cache-Control' => 'no-store',
            ]);
        });
    }

    #[Route('/{id}/preview', name: self::ROUTE_PREFIX.'preview', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function preview(int $id): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->campaigns->preview($id)));
    }

    #[Route('/{id}/test', name: self::ROUTE_PREFIX.'test', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function test(Request $request, int $id): JsonResponse
    {
        return $this->guarded(function () use ($request, $id): JsonResponse {
            $addresses = self::body($request)['addresses'] ?? [];
            $sent = $this->campaigns->test($id, is_array($addresses) ? array_values(array_filter($addresses, is_string(...))) : []);

            return new JsonResponse(['sent' => $sent]);
        });
    }

    #[Route('/{id}/schedule', name: self::ROUTE_PREFIX.'schedule', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function schedule(Request $request, int $id): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->campaigns->view($this->campaigns->schedule($id, self::text(self::body($request), 'at')))));
    }

    #[Route('/{id}/schedule', name: self::ROUTE_PREFIX.'unschedule', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function unschedule(int $id): JsonResponse
    {
        return $this->guarded(fn (): JsonResponse => new JsonResponse($this->campaigns->view($this->campaigns->unschedule($id))));
    }

    /** The real sending: the body says how many people the person saw, and, for a big list, the name of the campaign typed. */
    #[Route('/{id}/send', name: self::ROUTE_PREFIX.'send', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function send(Request $request, int $id): JsonResponse
    {
        return $this->guarded(function () use ($request, $id): JsonResponse {
            $body = self::body($request);
            $expected = is_int($body['recipients'] ?? null) ? $body['recipients'] : -1;

            return new JsonResponse($this->campaigns->view($this->campaigns->send($id, $expected, self::nullableText($body, 'confirm'))));
        });
    }

    #[Route('/{id}/cancel', name: self::ROUTE_PREFIX.'cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id): JsonResponse
    {
        return $this->guarded(function () use ($id): JsonResponse {
            $skipped = $this->campaigns->cancel($id);

            return new JsonResponse(['skipped' => $skipped] + $this->campaigns->view($this->campaigns->get($id)));
        });
    }

    #[Route('/{id}/retry', name: self::ROUTE_PREFIX.'retry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retry(int $id): JsonResponse
    {
        return $this->guarded(function () use ($id): JsonResponse {
            $again = $this->campaigns->retry($id);

            return new JsonResponse(['again' => $again] + $this->campaigns->view($this->campaigns->get($id)));
        });
    }
}
