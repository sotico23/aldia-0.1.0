import { Coins, Copy, Landmark, QrCode } from 'lucide-react';
import { useState } from 'react';

export interface PublicBankAccount {
    id: number;
    bank_name: string;
    account_type: string;
    account_number: string;
    holder_name: string;
    holder_rut: string | null;
    email: string | null;
    currency: string;
    notes: string | null;
}

export interface PublicBinancePay {
    id: number;
    pay_id: string | null;
    holder_label: string | null;
    qr_url: string | null;
    notes: string | null;
}

export interface PublicCryptoWallet {
    id: number;
    wallet_name: string;
    currency: string;
    network: string | null;
    address: string | null;
    pay_id: string | null;
    holder_label: string | null;
    qr_url: string | null;
    notes: string | null;
}

export interface StorePaymentDetails {
    bank_accounts: PublicBankAccount[];
    binance_pay: PublicBinancePay | null;
    crypto_wallets: PublicCryptoWallet[];
}

interface Props {
    metodoPago?: string | null;
    paymentDetails?: StorePaymentDetails | null;
}

export default function PaymentDetailsPreview({
    metodoPago,
    paymentDetails,
}: Props) {
    const [copied, setCopied] = useState<string>('');

    if (!paymentDetails || !metodoPago) {
        return null;
    }

    const method = metodoPago.toLowerCase();

    const copyText = (value: string, label: string) => {
        navigator.clipboard?.writeText(value);
        setCopied(label);
        setTimeout(() => {
            setCopied((current) => (current === label ? '' : current));
        }, 2000);
    };

    if (
        method === 'transferencia' &&
        paymentDetails.bank_accounts &&
        paymentDetails.bank_accounts.length > 0
    ) {
        return (
            <div className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs dark:border-slate-700 dark:bg-slate-800/60">
                <div className="flex items-center justify-between">
                    <span className="flex items-center gap-1.5 font-semibold text-slate-900 dark:text-white">
                        <Landmark className="h-3.5 w-3.5 text-primary" />
                        Datos para transferencia
                    </span>
                    {copied && (
                        <span className="font-medium text-emerald-600">
                            {copied} copiado
                        </span>
                    )}
                </div>
                <div className="space-y-2">
                    {paymentDetails.bank_accounts.map((account) => (
                        <div
                            key={account.id}
                            className="rounded-lg border border-slate-200 bg-white p-2.5 dark:border-slate-700 dark:bg-slate-900"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="font-semibold text-slate-900 dark:text-white">
                                    {account.bank_name} · {account.account_type}
                                </span>
                                <button
                                    type="button"
                                    onClick={() =>
                                        copyText(
                                            account.account_number,
                                            'N° cuenta',
                                        )
                                    }
                                    className="inline-flex items-center gap-1 font-semibold text-primary hover:underline"
                                >
                                    <Copy className="h-3 w-3" />
                                    Copiar
                                </button>
                            </div>
                            <p className="mt-0.5 font-mono text-slate-800 dark:text-slate-200">
                                N° {account.account_number} ({account.currency})
                            </p>
                            <p className="text-slate-600 dark:text-slate-400">
                                Titular: {account.holder_name}
                                {account.holder_rut
                                    ? ` · RUT: ${account.holder_rut}`
                                    : ''}
                            </p>
                            {account.email && (
                                <p className="text-slate-500 dark:text-slate-400">
                                    {account.email}
                                </p>
                            )}
                            {account.notes && (
                                <p className="mt-0.5 text-slate-500">
                                    {account.notes}
                                </p>
                            )}
                        </div>
                    ))}
                </div>
            </div>
        );
    }

    if (method === 'binance_pay' && paymentDetails.binance_pay) {
        const bp = paymentDetails.binance_pay;
        return (
            <div className="space-y-2 rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-xs dark:border-amber-900/40 dark:bg-amber-950/20">
                <div className="flex items-center justify-between">
                    <span className="flex items-center gap-1.5 font-semibold text-slate-900 dark:text-white">
                        <QrCode className="h-3.5 w-3.5 text-amber-600" />
                        Paga con Binance Pay
                    </span>
                    {copied && (
                        <span className="font-medium text-emerald-600">
                            {copied} copiado
                        </span>
                    )}
                </div>
                {bp.qr_url && (
                    <div className="flex justify-center">
                        <img
                            src={bp.qr_url}
                            alt="QR Binance Pay"
                            className="h-36 w-36 rounded-lg border bg-white object-contain p-1"
                        />
                    </div>
                )}
                {bp.pay_id && (
                    <div className="flex items-center justify-between gap-2 rounded-lg border border-amber-200 bg-white px-2.5 py-1.5 dark:border-amber-900/50 dark:bg-slate-900">
                        <span>
                            Pay ID:{' '}
                            <strong className="font-mono">{bp.pay_id}</strong>
                        </span>
                        <button
                            type="button"
                            onClick={() => copyText(bp.pay_id!, 'Pay ID')}
                            className="inline-flex items-center gap-1 font-semibold text-primary hover:underline"
                        >
                            <Copy className="h-3 w-3" />
                            Copiar
                        </button>
                    </div>
                )}
                {bp.holder_label && (
                    <p className="text-slate-700 dark:text-slate-300">
                        Alias: {bp.holder_label}
                    </p>
                )}
                {bp.notes && (
                    <p className="text-slate-600 dark:text-slate-400">
                        {bp.notes}
                    </p>
                )}
            </div>
        );
    }

    if (
        method === 'cripto' &&
        paymentDetails.crypto_wallets &&
        paymentDetails.crypto_wallets.length > 0
    ) {
        return (
            <div className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs dark:border-slate-700 dark:bg-slate-800/60">
                <div className="flex items-center justify-between">
                    <span className="flex items-center gap-1.5 font-semibold text-slate-900 dark:text-white">
                        <Coins className="h-3.5 w-3.5 text-amber-500" />
                        Billeteras Cripto aceptadas
                    </span>
                    {copied && (
                        <span className="font-medium text-emerald-600">
                            {copied} copiado
                        </span>
                    )}
                </div>
                <div className="space-y-2">
                    {paymentDetails.crypto_wallets.map((wallet) => (
                        <div
                            key={wallet.id}
                            className="space-y-1 rounded-lg border border-slate-200 bg-white p-2.5 dark:border-slate-700 dark:bg-slate-900"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="font-semibold text-slate-900 dark:text-white">
                                    {wallet.wallet_name} · {wallet.currency}
                                    {wallet.network
                                        ? ` (${wallet.network})`
                                        : ''}
                                </span>
                                {wallet.address && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            copyText(
                                                wallet.address!,
                                                wallet.currency,
                                            )
                                        }
                                        className="inline-flex items-center gap-1 font-semibold text-primary hover:underline"
                                    >
                                        <Copy className="h-3 w-3" />
                                        Copiar
                                    </button>
                                )}
                            </div>
                            {wallet.address && (
                                <p className="font-mono break-all text-slate-800 dark:text-slate-200">
                                    {wallet.address}
                                </p>
                            )}
                            {wallet.pay_id && (
                                <p className="text-slate-600 dark:text-slate-400">
                                    Memo / Tag: {wallet.pay_id}
                                </p>
                            )}
                            {wallet.qr_url && (
                                <img
                                    src={wallet.qr_url}
                                    alt={`QR ${wallet.currency}`}
                                    className="mt-1 h-24 w-24 rounded border bg-white object-contain p-0.5"
                                />
                            )}
                            {wallet.notes && (
                                <p className="text-slate-500">{wallet.notes}</p>
                            )}
                        </div>
                    ))}
                </div>
            </div>
        );
    }

    return null;
}
