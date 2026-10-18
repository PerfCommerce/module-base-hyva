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
use PerfCommerce\Base\Model\Email\AsyncPublisher;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\SyncSender;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento perfcommerce:email:test --to=<address> [--mode=sync|async]
 *
 * Sends (sync) or queues (async) the perfcommerce_base_test_email template and prints the outcome, errors included.
 * The --mode option ignores the "Send Asynchronously" setting so both paths can be tested.
 */
class SendTestEmail extends Command
{
    private const OPTION_TO = 'to';
    private const OPTION_STORE = 'store';
    private const OPTION_IDENTITY = 'identity';
    private const OPTION_TEMPLATE = 'template';
    private const OPTION_MODE = 'mode';
    private const MODE_SYNC = 'sync';
    private const MODE_ASYNC = 'async';
    private const DEFAULT_TEMPLATE = 'perfcommerce_base_test_email';

    /**
     * @param State $appState
     * @param SyncSender $syncSender
     * @param AsyncPublisher $asyncPublisher
     * @param EmailMessageInterfaceFactory $emailMessageFactory
     * @param AddressInterfaceFactory $addressFactory
     */
    public function __construct(
        private readonly State $appState,
        private readonly SyncSender $syncSender,
        private readonly AsyncPublisher $asyncPublisher,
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
            ->setDescription('Send or queue a PerfCommerce test email and report the result.')
            ->addOption(self::OPTION_TO, null, InputOption::VALUE_REQUIRED, 'Recipient address')
            ->addOption(self::OPTION_STORE, null, InputOption::VALUE_REQUIRED, 'Store view ID', '1')
            ->addOption(self::OPTION_IDENTITY, null, InputOption::VALUE_REQUIRED, $identities, 'general')
            ->addOption(self::OPTION_TEMPLATE, null, InputOption::VALUE_REQUIRED, 'Template', self::DEFAULT_TEMPLATE)
            ->addOption(self::OPTION_MODE, null, InputOption::VALUE_REQUIRED, 'sync|async', self::MODE_SYNC);
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $to = (string) $input->getOption(self::OPTION_TO);
        $identity = SenderIdentity::tryFrom((string) $input->getOption(self::OPTION_IDENTITY));
        $mode = (string) $input->getOption(self::OPTION_MODE);
        if ($to === '' || $identity === null || !in_array($mode, [self::MODE_SYNC, self::MODE_ASYNC], true)) {
            $output->writeln('<error>--to is required, --mode must be sync or async and --identity one of: '
                . implode(', ', array_column(SenderIdentity::cases(), 'value')) . '</error>');
            return Cli::RETURN_FAILURE;
        }

        $message = $this->emailMessageFactory->create([
            'storeId' => (int) $input->getOption(self::OPTION_STORE),
            'templateIdentifier' => (string) $input->getOption(self::OPTION_TEMPLATE),
            'senderIdentity' => $identity,
            'to' => [$this->addressFactory->create(['email' => $to])],
            'templateVars' => ['sent_at' => gmdate('Y-m-d H:i:s') . ' UTC', 'mode' => $mode],
        ]);

        try {
            if ($mode === self::MODE_ASYNC) {
                $this->asyncPublisher->publish($message);
            } else {
                $this->appState->emulateAreaCode(Area::AREA_FRONTEND, fn () => $this->syncSender->send($message));
            }
        } catch (InvalidMessageException $e) {
            foreach ($e->getErrors() as $error) {
                $output->writeln('<error>' . $error . '</error>');
            }
            return Cli::RETURN_FAILURE;
        } catch (\Exception $e) {
            $output->writeln('<error>Sending failed: ' . $e->getMessage() . '</error>');
            return Cli::RETURN_FAILURE;
        }

        if ($mode === self::MODE_ASYNC) {
            $output->writeln('<info>Test email to ' . $to . ' queued. Deliver it with: '
                . 'bin/magento queue:consumers:start ' . AsyncPublisher::TOPIC . ' --max-messages=10</info>');
            return Cli::RETURN_SUCCESS;
        }
        $output->writeln('<info>Test email sent to ' . $to . '.</info>');
        return Cli::RETURN_SUCCESS;
    }
}
