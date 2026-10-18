<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use Magento\Framework\App\Area;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\MailException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\Translate\Inline\StateInterface as InlineTranslation;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;

/**
 * Validates and sends a message immediately through Magento's TransportBuilder. Throws on failure.
 *
 * Store emulation: the "area" and "store" template options make the email template render the body and subject
 * inside its own environment emulation (theme, locale, store). Emulation does not nest, so this class must not
 * start one around the send.
 */
class SyncSender
{
    /**
     * @param MessageValidator $validator
     * @param TransportBuilderFactory $transportBuilderFactory
     * @param InlineTranslation $inlineTranslation
     */
    public function __construct(
        private readonly MessageValidator $validator,
        private readonly TransportBuilderFactory $transportBuilderFactory,
        private readonly InlineTranslation $inlineTranslation
    ) {
    }

    /**
     * Validate and send the message.
     *
     * @param EmailMessageInterface $message
     * @return void
     * @throws InvalidMessageException
     * @throws MailException When the mail server rejects or cannot be reached.
     * @throws LocalizedException When the template cannot be loaded or rendered.
     */
    public function send(EmailMessageInterface $message): void
    {
        $this->validator->validate($message);

        $this->inlineTranslation->suspend();
        try {
            $this->buildTransport($message)->getTransport()->sendMessage();
        } finally {
            $this->inlineTranslation->resume();
        }
    }

    /**
     * Configure a fresh TransportBuilder for the message.
     *
     * A new builder per send: TransportBuilder only resets itself inside getTransport(), so with a shared
     * instance, recipients added before a failure would leak into the next email sent by the same process.
     *
     * @param EmailMessageInterface $message
     * @return TransportBuilder
     * @throws MailException When the sender identity cannot be resolved.
     */
    private function buildTransport(EmailMessageInterface $message): TransportBuilder
    {
        $storeId = $message->getStoreId();
        $builder = $this->transportBuilderFactory->create();
        $builder->setTemplateIdentifier($message->getTemplateIdentifier())
            ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
            ->setTemplateVars($message->getTemplateVars())
            ->setFromByScope($message->getSenderIdentity()->value, $storeId);

        foreach ($message->getTo() as $address) {
            $builder->addTo($address->getEmail(), (string) $address->getName());
        }
        foreach ($message->getCc() as $address) {
            $builder->addCc($address->getEmail(), (string) $address->getName());
        }
        foreach ($message->getBcc() as $address) {
            $builder->addBcc($address->getEmail());
        }
        $replyTo = $message->getReplyTo();
        if ($replyTo !== null) {
            $builder->setReplyTo($replyTo->getEmail(), $replyTo->getName());
        }

        return $builder;
    }
}
