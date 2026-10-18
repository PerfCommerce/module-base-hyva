<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Console\Cli;
use PerfCommerce\Base\Api\Data\AddressInterfaceFactory;
use PerfCommerce\Base\Api\Data\EmailMessageInterfaceFactory;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\SyncSender;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento perfcommerce:email:test --to=<address>
 *
 * Sends the perfcommerce_base_test_email template and prints the outcome (errors included).
 */
class SendTestEmail extends Command
{
    private const OPTION_TO = 'to';
    private const OPTION_STORE = 'store';
    private const OPTION_IDENTITY = 'identity';
    private const OPTION_TEMPLATE = 'template';
    private const DEFAULT_TEMPLATE = 'perfcommerce_base_test_email';

    /**
     * @param State $appState
     * @param SyncSender $syncSender
     * @param EmailMessageInterfaceFactory $emailMessageFactory
     * @param AddressInterfaceFactory $addressFactory
     */
    public function __construct(
        private readonly State $appState,
        private readonly SyncSender $syncSender,
        private readonly EmailMessageInterfaceFactory $emailMessageFactory,
        private readonly AddressInterfaceFactory $addressFactory
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $identities = implode('|', array_column(SenderIdentity::cases(), 'value'));
        $this->setName('perfcommerce:email:test')
            ->setDescription('Send a PerfCommerce test email (synchronously) and report the result.')
            ->addOption(self::OPTION_TO, null, InputOption::VALUE_REQUIRED, 'Recipient address')
            ->addOption(self::OPTION_STORE, null, InputOption::VALUE_REQUIRED, 'Store view ID', '1')
            ->addOption(self::OPTION_IDENTITY, null, InputOption::VALUE_REQUIRED, $identities, 'general')
            ->addOption(self::OPTION_TEMPLATE, null, InputOption::VALUE_REQUIRED, 'Template', self::DEFAULT_TEMPLATE);
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $to = (string) $input->getOption(self::OPTION_TO);
        $identity = SenderIdentity::tryFrom((string) $input->getOption(self::OPTION_IDENTITY));
        if ($to === '' || $identity === null) {
            $output->writeln('<error>--to is required and --identity must be one of: '
                . implode(', ', array_column(SenderIdentity::cases(), 'value')) . '</error>');
            return Cli::RETURN_FAILURE;
        }

        $message = $this->emailMessageFactory->create([
            'storeId' => (int) $input->getOption(self::OPTION_STORE),
            'templateIdentifier' => (string) $input->getOption(self::OPTION_TEMPLATE),
            'senderIdentity' => $identity,
            'to' => [$this->addressFactory->create(['email' => $to])],
            'templateVars' => ['sent_at' => gmdate('Y-m-d H:i:s') . ' UTC', 'mode' => 'sync'],
        ]);

        try {
            $this->appState->emulateAreaCode(Area::AREA_FRONTEND, fn () => $this->syncSender->send($message));
        } catch (InvalidMessageException $e) {
            foreach ($e->getErrors() as $error) {
                $output->writeln('<error>' . $error . '</error>');
            }
            return Cli::RETURN_FAILURE;
        } catch (\Exception $e) {
            $output->writeln('<error>Sending failed: ' . $e->getMessage() . '</error>');
            return Cli::RETURN_FAILURE;
        }

        $output->writeln('<info>Test email sent to ' . $to . '.</info>');
        return Cli::RETURN_SUCCESS;
    }
}
