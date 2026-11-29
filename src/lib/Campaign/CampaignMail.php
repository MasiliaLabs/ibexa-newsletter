<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * The mail that goes out: the rendered campaign for an address, with the headers that let a mail client offer "unsubscribe" itself (a
 * link and the one-click form of RFC 8058, which the unsubscribe route accepts as a POST) and mark the mail as bulk.
 *
 * @internal
 */
final class CampaignMail
{
    public static function build(RenderedCampaign $rendered, string $to, bool $test = false): Email
    {
        $email = (new Email())
            ->from(new Address($rendered->fromAddress))
            ->to(new Address($to))
            ->subject(($test ? '[Test] ' : '').$rendered->subject)
            ->html($rendered->html)
            ->text($rendered->text);
        $headers = $email->getHeaders();
        $headers->addTextHeader('Precedence', 'bulk');
        if (!$test && $rendered->unsubscribeUrl !== CampaignRenderer::PREVIEW_UNSUBSCRIBE) {
            $headers->addTextHeader('List-Unsubscribe', '<'.$rendered->unsubscribeUrl.'>');
            $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }

        return $email;
    }
}
