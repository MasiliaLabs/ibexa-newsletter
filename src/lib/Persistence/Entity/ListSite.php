<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The list a siteaccess has, as it was chosen in the admin. It comes before the `list_id` setting of the siteaccess, which stays the
 * answer for a siteaccess that has no link. A siteaccess has one list; a list can have many siteaccesses.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_newsletter_list_site')]
#[ORM\Index(name: 'IDX_NEWSLETTER_LIST_SITE_LIST', columns: ['list_id'])]
class ListSite
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $siteaccess;

    #[ORM\Column(name: 'list_id', type: Types::STRING, length: 64)]
    private string $listId;

    public function __construct(string $siteaccess, string $listId)
    {
        $this->siteaccess = $siteaccess;
        $this->listId = $listId;
    }

    public function getSiteaccess(): string
    {
        return $this->siteaccess;
    }

    public function getListId(): string
    {
        return $this->listId;
    }
}
