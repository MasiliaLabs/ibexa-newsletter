<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use Ibexa\Contracts\Core\Repository\ContentService;
use Throwable;

/**
 * The names of Ibexa contents, as the person looking may read them: one they may not read, or that is gone, is shown by its number.
 *
 * @internal
 */
final readonly class ContentNames
{
    public function __construct(private ContentService $contents)
    {
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array{id: int, name: string}> In the order given
     */
    public function for(array $ids): array
    {
        $named = [];
        foreach ($ids as $id) {
            try {
                $name = $this->contents->loadContentInfo($id)->getName();
            } catch (Throwable) {
                $name = null;
            }
            $named[] = ['id' => $id, 'name' => $name === null || $name === '' ? '#'.$id : $name];
        }

        return $named;
    }
}
