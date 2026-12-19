<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Messenger\Handler;

use App\Entity\Transaction;
use App\Entity\Wallet;
use App\Enum\TransactionTypeEnum;
use App\Enum\WalletTypeEnum;
use App\Message\DeliverWebhook;
use App\Message\NotifyTransactionOnDiscord;
use App\Message\PublishTransactionNotification;
use App\Message\TransactionCommitted;
use App\Repository\TransactionRepository;
use App\Service\Messenger\Handler\TransactionCommittedHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;

class TransactionCommittedHandlerTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('fanOutCases')]
    public function testItDispatchesOneMessagePerSideEffect(Transaction $transaction, array $expected): void
    {
        $subscribers = [
            ['name' => 'ytcg', 'url' => 'http://ytcg/hook', 'secret' => 's'],
            ['name' => 'other', 'url' => 'http://other/hook', 'secret' => 's'],
            ['name' => 'disabled', 'url' => '', 'secret' => ''],
        ];
        $dispatched = [];
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(
            static function (object $message) use (&$dispatched): Envelope {
                $dispatched[] = $message;

                return new Envelope($message);
            },
        );

        $this->handler($transaction, $bus, $subscribers)(new TransactionCommitted('id'));

        $this->assertSame($expected, array_map(
            static fn (object $message): string => $message instanceof DeliverWebhook ? 'webhook:' . $message->subscriber : $message::class,
            $dispatched,
        ));
        foreach ($dispatched as $message) {
            $this->assertSame('id', $message->transactionId);
        }
    }

    /**
     * @return iterable<string, array{Transaction, list<string>}>
     */
    public static function fanOutCases(): iterable
    {
        $player = new Wallet()->setType(WalletTypeEnum::USER);
        $bank = new Wallet()->setType(WalletTypeEnum::BANK);
        $everything = [NotifyTransactionOnDiscord::class, PublishTransactionNotification::class, 'webhook:ytcg', 'webhook:other'];

        yield 'bank to player' => [new Transaction()->setType(TransactionTypeEnum::CLASSIC)->setWalletFrom($bank)->setWalletTo($player), $everything];
        yield 'player to bank' => [new Transaction()->setType(TransactionTypeEnum::CLASSIC)->setWalletFrom($player)->setWalletTo($bank), $everything];
        yield 'welcome bonus' => [new Transaction()->setType(TransactionTypeEnum::WELCOME_BONUS)->setWalletFrom($bank)->setWalletTo($player), $everything];
        yield 'mint' => [new Transaction()->setType(TransactionTypeEnum::MINT)->setWalletTo($bank), [NotifyTransactionOnDiscord::class]];
        yield 'burn' => [new Transaction()->setType(TransactionTypeEnum::BURN)->setWalletFrom($bank), [NotifyTransactionOnDiscord::class]];
    }

    public function testAMissingTransactionIsNotRetried(): void
    {
        $this->expectException(UnrecoverableMessageHandlingException::class);

        $this->handler(null, $this->createStub(MessageBusInterface::class))(new TransactionCommitted('missing'));
    }

    /**
     * @param list<array{name: string, url: string, secret: string}> $subscribers
     */
    private function handler(?Transaction $transaction, MessageBusInterface $bus, array $subscribers = []): TransactionCommittedHandler
    {
        $repository = $this->createStub(TransactionRepository::class);
        $repository->method('find')->willReturn($transaction);

        return new TransactionCommittedHandler($repository, $bus, $subscribers);
    }
}
