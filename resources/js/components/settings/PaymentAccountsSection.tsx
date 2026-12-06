import { router } from '@inertiajs/react';
import {
    Coins,
    Copy,
    Edit2,
    Landmark,
    Plus,
    QrCode,
    Save,
    Trash2,
    Upload,
    Wallet,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';

export interface BankAccountItem {
    id: number;
    bank_name: string;
    account_type: string;
    account_number: string;
    holder_name: string;
    holder_rut: string | null;
    email: string | null;
    currency: string;
    notes: string | null;
    is_active: boolean;
}

export interface BinancePayItem {
    id: number;
    pay_id: string | null;
    holder_label: string | null;
    qr_url: string | null;
    notes: string | null;
    is_active: boolean;
}

export interface CryptoWalletItem {
    id: number;
    wallet_name: string;
    currency: string;
    network: string | null;
    address: string | null;
    pay_id: string | null;
    holder_label: string | null;
    qr_url: string | null;
    notes: string | null;
    is_active: boolean;
}

interface Props {
    bankAccounts: BankAccountItem[];
    binancePay: BinancePayItem | null;
    cryptoWallets: CryptoWalletItem[];
}

const ACCOUNT_TYPES = [
    'Cuenta Corriente',
    'Cuenta Vista / CuentaRUT',
    'Cuenta de Ahorro',
    'Cuenta Digital',
    'Otra',
];

const POPULAR_BANKS = [
    'Banco de Chile',
    'BancoEstado',
    'Santander',
    'BCI',
    'Scotiabank',
    'Itaú',
    'Banco BICE',
    'Banco Security',
    'Banco Falabella',
    'Banco Ripley',
    'Tenpo',
    'Mercado Pago',
    'Coopeuch',
];

const CRYPTO_PRESETS = [
    {
        label: 'USDT · TRC20 (Tron)',
        wallet_name: 'Trust Wallet / TronLink',
        currency: 'USDT',
        network: 'TRC20',
    },
    {
        label: 'USDT · ERC20 (MetaMask)',
        wallet_name: 'MetaMask',
        currency: 'USDT',
        network: 'ERC20',
    },
    {
        label: 'USDT · BEP20 (BNB Chain)',
        wallet_name: 'Trust Wallet',
        currency: 'USDT',
        network: 'BEP20',
    },
    {
        label: 'USDC · Polygon',
        wallet_name: 'Coinbase Wallet',
        currency: 'USDC',
        network: 'Polygon',
    },
    {
        label: 'Bitcoin (BTC)',
        wallet_name: 'Bitcoin Wallet / Ledger',
        currency: 'BTC',
        network: 'Bitcoin',
    },
    {
        label: 'Ethereum (ETH)',
        wallet_name: 'MetaMask',
        currency: 'ETH',
        network: 'ERC20',
    },
    {
        label: 'Solana (SOL)',
        wallet_name: 'Phantom',
        currency: 'SOL',
        network: 'Solana',
    },
    {
        label: 'BNB · BEP20',
        wallet_name: 'Trust Wallet',
        currency: 'BNB',
        network: 'BEP20',
    },
    {
        label: 'TON (Tonkeeper)',
        wallet_name: 'Tonkeeper',
        currency: 'TON',
        network: 'TON',
    },
    {
        label: 'Bybit / OKX',
        wallet_name: 'OKX Wallet',
        currency: 'USDT',
        network: 'TRC20',
    },
];

const emptyBankForm = {
    bank_name: '',
    account_type: 'Cuenta Vista / CuentaRUT',
    account_number: '',
    holder_name: '',
    holder_rut: '',
    email: '',
    currency: 'CLP',
    notes: '',
    is_active: true,
};

const emptyWalletForm = {
    wallet_name: '',
    currency: 'USDT',
    network: 'TRC20',
    address: '',
    pay_id: '',
    holder_label: '',
    notes: '',
    is_active: true,
};

export default function PaymentAccountsSection({
    bankAccounts,
    binancePay,
    cryptoWallets,
}: Props) {
    // Bank accounts state
    const [bankFormOpen, setBankFormOpen] = useState(false);
    const [editingBankId, setEditingBankId] = useState<number | null>(null);
    const [bankForm, setBankForm] = useState(emptyBankForm);
    const [savingBank, setSavingBank] = useState(false);

    // Binance Pay state
    const [binanceForm, setBinanceForm] = useState({
        pay_id: binancePay?.pay_id || '',
        holder_label: binancePay?.holder_label || '',
        notes: binancePay?.notes || '',
        is_active: binancePay?.is_active ?? true,
    });
    const [binanceQrFile, setBinanceQrFile] = useState<File | null>(null);
    const [binanceQrPreview, setBinanceQrPreview] = useState<string | null>(
        null,
    );
    const [removeBinanceQr, setRemoveBinanceQr] = useState(false);
    const [savingBinance, setSavingBinance] = useState(false);
    const binanceInputRef = useRef<HTMLInputElement>(null);

    // Crypto wallets state
    const [walletFormOpen, setWalletFormOpen] = useState(false);
    const [editingWalletId, setEditingWalletId] = useState<number | null>(null);
    const [walletForm, setWalletForm] = useState(emptyWalletForm);
    const [walletQrFile, setWalletQrFile] = useState<File | null>(null);
    const [walletQrPreview, setWalletQrPreview] = useState<string | null>(null);
    const [removeWalletQr, setRemoveWalletQr] = useState(false);
    const [savingWallet, setSavingWallet] = useState(false);
    const walletQrInputRef = useRef<HTMLInputElement>(null);

    const copyText = async (value: string, label: string) => {
        try {
            await navigator.clipboard.writeText(value);
            toast.success(`${label} copiado`);
        } catch {
            toast.error('No se pudo copiar al portapapeles');
        }
    };

    const openNewBankForm = () => {
        setEditingBankId(null);
        setBankForm(emptyBankForm);
        setBankFormOpen(true);
    };

    const openEditBankForm = (account: BankAccountItem) => {
        setEditingBankId(account.id);
        setBankForm({
            bank_name: account.bank_name,
            account_type: account.account_type,
            account_number: account.account_number,
            holder_name: account.holder_name,
            holder_rut: account.holder_rut || '',
            email: account.email || '',
            currency: account.currency || 'CLP',
            notes: account.notes || '',
            is_active: account.is_active,
        });
        setBankFormOpen(true);
    };

    const handleSaveBank = (e: React.FormEvent) => {
        e.preventDefault();
        setSavingBank(true);

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setSavingBank(false);
                setBankFormOpen(false);
                setEditingBankId(null);
                setBankForm(emptyBankForm);
                toast.success(
                    editingBankId
                        ? 'Cuenta bancaria actualizada'
                        : 'Cuenta bancaria agregada',
                );
            },
            onError: () => {
                setSavingBank(false);
                toast.error('Revisa los datos de la cuenta bancaria');
            },
        };

        if (editingBankId) {
            router.patch(
                `/mi-informacion/cuentas-bancarias/${editingBankId}`,
                bankForm,
                options,
            );
        } else {
            router.post(
                '/mi-informacion/cuentas-bancarias',
                bankForm,
                options,
            );
        }
    };

    const toggleBankActive = (account: BankAccountItem, active: boolean) => {
        router.patch(
            `/mi-informacion/cuentas-bancarias/${account.id}`,
            { is_active: active },
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success(
                        active
                            ? 'Cuenta activada para la tienda'
                            : 'Cuenta desactivada',
                    ),
            },
        );
    };

    const deleteBankAccount = (id: number) => {
        router.delete(`/mi-informacion/cuentas-bancarias/${id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Cuenta bancaria eliminada'),
        });
    };

    const handleBinanceQrFile = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        if (file) {
            setBinanceQrFile(file);
            setRemoveBinanceQr(false);
            const reader = new FileReader();
            reader.onload = () => setBinanceQrPreview(reader.result as string);
            reader.readAsDataURL(file);
        }
    };

    const handleSaveBinancePay = (e: React.FormEvent) => {
        e.preventDefault();
        setSavingBinance(true);

        const form = new FormData();
        form.append('pay_id', binanceForm.pay_id);
        form.append('holder_label', binanceForm.holder_label);
        form.append('notes', binanceForm.notes);
        form.append('is_active', binanceForm.is_active ? '1' : '0');
        if (binanceQrFile) {
            form.append('qr_image', binanceQrFile);
        }
        if (removeBinanceQr) {
            form.append('remove_qr', '1');
        }

        router.post('/mi-informacion/binance-pay', form, {
            preserveScroll: true,
            onSuccess: () => {
                setSavingBinance(false);
                setBinanceQrFile(null);
                setBinanceQrPreview(null);
                setRemoveBinanceQr(false);
                toast.success('Binance Pay actualizado correctamente');
            },
            onError: (errors) => {
                setSavingBinance(false);
                toast.error(
                    errors.qr_image ||
                        'Debes subir el QR o ingresar tu Binance Pay ID',
                );
            },
        });
    };

    const openNewWalletForm = () => {
        setEditingWalletId(null);
        setWalletForm(emptyWalletForm);
        setWalletQrFile(null);
        setWalletQrPreview(null);
        setRemoveWalletQr(false);
        setWalletFormOpen(true);
    };

    const openEditWalletForm = (wallet: CryptoWalletItem) => {
        setEditingWalletId(wallet.id);
        setWalletForm({
            wallet_name: wallet.wallet_name,
            currency: wallet.currency,
            network: wallet.network || '',
            address: wallet.address || '',
            pay_id: wallet.pay_id || '',
            holder_label: wallet.holder_label || '',
            notes: wallet.notes || '',
            is_active: wallet.is_active,
        });
        setWalletQrFile(null);
        setWalletQrPreview(wallet.qr_url);
        setRemoveWalletQr(false);
        setWalletFormOpen(true);
    };

    const handleWalletQrFile = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        if (file) {
            setWalletQrFile(file);
            setRemoveWalletQr(false);
            const reader = new FileReader();
            reader.onload = () => setWalletQrPreview(reader.result as string);
            reader.readAsDataURL(file);
        }
    };

    const handleSaveWallet = (e: React.FormEvent) => {
        e.preventDefault();
        setSavingWallet(true);

        const form = new FormData();
        if (editingWalletId) {
            form.append('_method', 'PATCH');
        }
        form.append('wallet_name', walletForm.wallet_name);
        form.append('currency', walletForm.currency);
        form.append('network', walletForm.network);
        form.append('address', walletForm.address);
        form.append('pay_id', walletForm.pay_id);
        form.append('holder_label', walletForm.holder_label);
        form.append('notes', walletForm.notes);
        form.append('is_active', walletForm.is_active ? '1' : '0');
        if (walletQrFile) {
            form.append('qr_image', walletQrFile);
        }
        if (removeWalletQr) {
            form.append('remove_qr', '1');
        }

        const url = editingWalletId
            ? `/mi-informacion/billeteras-cripto/${editingWalletId}`
            : '/mi-informacion/billeteras-cripto';

        router.post(url, form, {
            preserveScroll: true,
            onSuccess: () => {
                setSavingWallet(false);
                setWalletFormOpen(false);
                setEditingWalletId(null);
                setWalletForm(emptyWalletForm);
                setWalletQrFile(null);
                setWalletQrPreview(null);
                setRemoveWalletQr(false);
                toast.success(
                    editingWalletId
                        ? 'Billetera cripto actualizada'
                        : 'Billetera cripto agregada',
                );
            },
            onError: () => {
                setSavingWallet(false);
                toast.error('Revisa los datos de la billetera cripto');
            },
        });
    };

    const toggleWalletActive = (wallet: CryptoWalletItem, active: boolean) => {
        router.patch(
            `/mi-informacion/billeteras-cripto/${wallet.id}`,
            { is_active: active },
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success(
                        active
                            ? 'Billetera activada para la tienda'
                            : 'Billetera desactivada',
                    ),
            },
        );
    };

    const deleteWallet = (id: number) => {
        router.delete(`/mi-informacion/billeteras-cripto/${id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Billetera cripto eliminada'),
        });
    };

    const currentBinanceQr = removeBinanceQr
        ? null
        : binanceQrPreview || binancePay?.qr_url || null;

    return (
        <>
            {/* Cuentas Bancarias para Transferencias */}
            <div className="rounded-lg border bg-card p-6 shadow-sm md:col-span-2">
                <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-start gap-2.5">
                        <Landmark className="mt-0.5 h-5 w-5 text-primary" />
                        <div>
                            <h3 className="font-semibold">
                                Cuentas Bancarias para Transferencias
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                Registra una o varias cuentas bancarias para
                                mostrarlas automáticamente cuando el cliente
                                elija transferencia en tu Marketplace y APK
                                Shop.
                            </p>
                        </div>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        onClick={openNewBankForm}
                    >
                        <Plus className="mr-1.5 h-4 w-4" />
                        Agregar cuenta
                    </Button>
                </div>

                {bankFormOpen && (
                    <form
                        onSubmit={handleSaveBank}
                        className="mb-5 space-y-4 rounded-lg border bg-muted/30 p-4"
                    >
                        <div className="flex items-center justify-between">
                            <h4 className="text-sm font-semibold">
                                {editingBankId
                                    ? 'Editar cuenta bancaria'
                                    : 'Nueva cuenta bancaria'}
                            </h4>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => setBankFormOpen(false)}
                            >
                                <X className="h-4 w-4" />
                            </Button>
                        </div>

                        <div className="grid gap-3 md:grid-cols-3">
                            <div>
                                <Label htmlFor="bank_name">Banco *</Label>
                                <Input
                                    id="bank_name"
                                    list="popular-banks-list"
                                    value={bankForm.bank_name}
                                    onChange={(e) =>
                                        setBankForm({
                                            ...bankForm,
                                            bank_name: e.target.value,
                                        })
                                    }
                                    placeholder="Ej: BancoEstado, BCI..."
                                    required
                                />
                                <datalist id="popular-banks-list">
                                    {POPULAR_BANKS.map((bank) => (
                                        <option key={bank} value={bank} />
                                    ))}
                                </datalist>
                            </div>

                            <div>
                                <Label htmlFor="account_type">
                                    Tipo de cuenta *
                                </Label>
                                <Select
                                    value={bankForm.account_type}
                                    onValueChange={(value) =>
                                        setBankForm({
                                            ...bankForm,
                                            account_type: value,
                                        })
                                    }
                                >
                                    <SelectTrigger id="account_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {ACCOUNT_TYPES.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {type}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div>
                                <Label htmlFor="account_number">
                                    Número de cuenta *
                                </Label>
                                <Input
                                    id="account_number"
                                    value={bankForm.account_number}
                                    onChange={(e) =>
                                        setBankForm({
                                            ...bankForm,
                                            account_number: e.target.value,
                                        })
                                    }
                                    placeholder="Ej: 12345678"
                                    required
                                />
                            </div>

                            <div>
                                <Label htmlFor="holder_name">Titular *</Label>
                                <Input
                                    id="holder_name"
                                    value={bankForm.holder_name}
                                    onChange={(e) =>
                                        setBankForm({
                                            ...bankForm,
                                            holder_name: e.target.value,
                                        })
                                    }
                                    placeholder="Nombre completo o razón social"
                                    required
                                />
                            </div>

                            <div>
                                <Label htmlFor="holder_rut">
                                    RUT / Documento
                                </Label>
                                <Input
                                    id="holder_rut"
                                    value={bankForm.holder_rut}
                                    onChange={(e) =>
                                        setBankForm({
                                            ...bankForm,
                                            holder_rut: e.target.value,
                                        })
                                    }
                                    placeholder="Ej: 12.345.678-9"
                                />
                            </div>

                            <div>
                                <Label htmlFor="bank_email">
                                    Email para comprobantes
                                </Label>
                                <Input
                                    id="bank_email"
                                    type="email"
                                    value={bankForm.email}
                                    onChange={(e) =>
                                        setBankForm({
                                            ...bankForm,
                                            email: e.target.value,
                                        })
                                    }
                                    placeholder="pagos@tuempresa.cl"
                                />
                            </div>
                        </div>

                        <div className="grid gap-3 md:grid-cols-4">
                            <div>
                                <Label htmlFor="bank_currency">Moneda</Label>
                                <Input
                                    id="bank_currency"
                                    value={bankForm.currency}
                                    onChange={(e) =>
                                        setBankForm({
                                            ...bankForm,
                                            currency: e.target.value,
                                        })
                                    }
                                    placeholder="CLP"
                                    maxLength={10}
                                />
                            </div>
                            <div className="md:col-span-3">
                                <Label htmlFor="bank_notes">
                                    Instrucciones adicionales (opcional)
                                </Label>
                                <Input
                                    id="bank_notes"
                                    value={bankForm.notes}
                                    onChange={(e) =>
                                        setBankForm({
                                            ...bankForm,
                                            notes: e.target.value,
                                        })
                                    }
                                    placeholder="Ej: Enviar comprobante por WhatsApp o chat del pedido"
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                            <div className="flex items-center gap-2">
                                <Switch
                                    id="bank_active"
                                    checked={bankForm.is_active}
                                    onCheckedChange={(checked) =>
                                        setBankForm({
                                            ...bankForm,
                                            is_active: checked,
                                        })
                                    }
                                />
                                <Label htmlFor="bank_active">
                                    Visible para clientes en Marketplace y APK
                                </Label>
                            </div>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setBankFormOpen(false)}
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={savingBank}
                                >
                                    <Save className="mr-1.5 h-4 w-4" />
                                    {savingBank
                                        ? 'Guardando...'
                                        : 'Guardar cuenta'}
                                </Button>
                            </div>
                        </div>
                    </form>
                )}

                {bankAccounts.length === 0 ? (
                    <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Aún no registras cuentas bancarias. Agrega una o varias
                        cuentas para facilitar los pagos por transferencia.
                    </div>
                ) : (
                    <div className="grid gap-3 md:grid-cols-2">
                        {bankAccounts.map((account) => (
                            <div
                                key={account.id}
                                className="flex flex-col justify-between rounded-lg border bg-background p-4"
                            >
                                <div className="space-y-1.5">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <span className="font-semibold">
                                                    {account.bank_name}
                                                </span>
                                                <Badge variant="secondary">
                                                    {account.account_type}
                                                </Badge>
                                                <Badge variant="outline">
                                                    {account.currency}
                                                </Badge>
                                            </div>
                                            <p className="mt-1 text-sm font-mono font-medium">
                                                N° {account.account_number}
                                            </p>
                                        </div>
                                        <Switch
                                            checked={account.is_active}
                                            onCheckedChange={(checked) =>
                                                toggleBankActive(
                                                    account,
                                                    checked,
                                                )
                                            }
                                            aria-label={`Activar ${account.bank_name}`}
                                        />
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Titular: {account.holder_name}
                                        {account.holder_rut
                                            ? ` · RUT: ${account.holder_rut}`
                                            : ''}
                                    </p>
                                    {account.email && (
                                        <p className="text-xs text-muted-foreground">
                                            Email: {account.email}
                                        </p>
                                    )}
                                    {account.notes && (
                                        <p className="text-xs text-muted-foreground">
                                            {account.notes}
                                        </p>
                                    )}
                                </div>
                                <div className="mt-3 flex items-center justify-end gap-1 border-t pt-2">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            copyText(
                                                account.account_number,
                                                'Número de cuenta',
                                            )
                                        }
                                    >
                                        <Copy className="mr-1 h-3.5 w-3.5" />
                                        Copiar
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            openEditBankForm(account)
                                        }
                                    >
                                        <Edit2 className="mr-1 h-3.5 w-3.5" />
                                        Editar
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="text-destructive hover:text-destructive"
                                        onClick={() =>
                                            deleteBankAccount(account.id)
                                        }
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Binance Pay y Billeteras Cripto */}
            <div className="rounded-lg border bg-card p-6 shadow-sm md:col-span-2">
                <div className="mb-5 flex items-start gap-2.5">
                    <Coins className="mt-0.5 h-5 w-5 text-amber-500" />
                    <div>
                        <h3 className="font-semibold">
                            Binance Pay y Billeteras Cripto
                        </h3>
                        <p className="text-xs text-muted-foreground">
                            Sube tu código QR de Binance Pay y registra tus
                            direcciones de las billeteras cripto más usadas para
                            habilitarlos en tu tienda y APK Shop.
                        </p>
                    </div>
                </div>

                {/* Subsección Binance Pay */}
                <form
                    onSubmit={handleSaveBinancePay}
                    className="mb-6 rounded-lg border bg-amber-50/40 p-4 dark:bg-amber-950/10"
                >
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <QrCode className="h-5 w-5 text-amber-600" />
                            <div>
                                <h4 className="text-sm font-semibold">
                                    Binance Pay (QR + Pay ID)
                                </h4>
                                <p className="text-xs text-muted-foreground">
                                    Permite a tus compradores pagar escaneando
                                    tu QR oficial de Binance Pay.
                                </p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Switch
                                id="binance_active"
                                checked={binanceForm.is_active}
                                onCheckedChange={(checked) =>
                                    setBinanceForm({
                                        ...binanceForm,
                                        is_active: checked,
                                    })
                                }
                            />
                            <Label
                                htmlFor="binance_active"
                                className="text-xs font-medium"
                            >
                                {binanceForm.is_active ? 'Activo' : 'Inactivo'}
                            </Label>
                        </div>
                    </div>

                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="flex flex-col items-center justify-center rounded-lg border bg-background p-3">
                            <div className="flex h-36 w-36 items-center justify-center overflow-hidden rounded-lg border bg-muted/30">
                                {currentBinanceQr ? (
                                    <img
                                        src={currentBinanceQr}
                                        alt="QR de Binance Pay"
                                        className="h-full w-full object-contain"
                                    />
                                ) : (
                                    <div className="flex flex-col items-center gap-1 text-center text-muted-foreground">
                                        <QrCode className="h-10 w-10" />
                                        <span className="text-[11px]">
                                            Sin QR cargado
                                        </span>
                                    </div>
                                )}
                            </div>
                            <input
                                ref={binanceInputRef}
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                className="hidden"
                                onChange={handleBinanceQrFile}
                            />
                            <div className="mt-3 flex flex-wrap justify-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        binanceInputRef.current?.click()
                                    }
                                >
                                    <Upload className="mr-1.5 h-3.5 w-3.5" />
                                    {currentBinanceQr
                                        ? 'Cambiar QR'
                                        : 'Subir QR'}
                                </Button>
                                {currentBinanceQr && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="text-destructive hover:text-destructive"
                                        onClick={() => {
                                            setBinanceQrFile(null);
                                            setBinanceQrPreview(null);
                                            setRemoveBinanceQr(true);
                                            if (binanceInputRef.current) {
                                                binanceInputRef.current.value =
                                                    '';
                                            }
                                        }}
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </Button>
                                )}
                            </div>
                        </div>

                        <div className="space-y-3 md:col-span-2">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="binance_pay_id">
                                        Binance Pay ID / UID
                                    </Label>
                                    <Input
                                        id="binance_pay_id"
                                        value={binanceForm.pay_id}
                                        onChange={(e) =>
                                            setBinanceForm({
                                                ...binanceForm,
                                                pay_id: e.target.value,
                                            })
                                        }
                                        placeholder="Ej: 123456789"
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="binance_holder_label">
                                        Alias / Nombre en Binance
                                    </Label>
                                    <Input
                                        id="binance_holder_label"
                                        value={binanceForm.holder_label}
                                        onChange={(e) =>
                                            setBinanceForm({
                                                ...binanceForm,
                                                holder_label: e.target.value,
                                            })
                                        }
                                        placeholder="Ej: MiTienda Oficial"
                                    />
                                </div>
                            </div>
                            <div>
                                <Label htmlFor="binance_notes">
                                    Instrucciones para el comprador
                                </Label>
                                <Textarea
                                    id="binance_notes"
                                    rows={2}
                                    value={binanceForm.notes}
                                    onChange={(e) =>
                                        setBinanceForm({
                                            ...binanceForm,
                                            notes: e.target.value,
                                        })
                                    }
                                    placeholder="Ej: Envía el equivalente en USDT o USDC y comparte el ID de transacción en el chat."
                                />
                            </div>
                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={savingBinance}
                                >
                                    <Save className="mr-1.5 h-4 w-4" />
                                    {savingBinance
                                        ? 'Guardando...'
                                        : 'Guardar Binance Pay'}
                                </Button>
                            </div>
                        </div>
                    </div>
                </form>

                {/* Subsección Billeteras Cripto Populares */}
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <Wallet className="h-4 w-4 text-primary" />
                            <h4 className="text-sm font-semibold">
                                Billeteras Cripto (USDT, BTC, ETH, SOL,
                                MetaMask, Trust Wallet, Phantom...)
                            </h4>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={openNewWalletForm}
                        >
                            <Plus className="mr-1.5 h-4 w-4" />
                            Agregar billetera cripto
                        </Button>
                    </div>

                    {walletFormOpen && (
                        <form
                            onSubmit={handleSaveWallet}
                            className="space-y-4 rounded-lg border bg-muted/30 p-4"
                        >
                            <div className="flex items-center justify-between">
                                <h5 className="text-sm font-semibold">
                                    {editingWalletId
                                        ? 'Editar billetera cripto'
                                        : 'Nueva billetera cripto'}
                                </h5>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setWalletFormOpen(false)}
                                >
                                    <X className="h-4 w-4" />
                                </Button>
                            </div>

                            <div>
                                <p className="mb-1.5 text-xs text-muted-foreground">
                                    Plantillas rápidas de redes y billeteras más
                                    usadas:
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {CRYPTO_PRESETS.map((preset) => (
                                        <button
                                            key={preset.label}
                                            type="button"
                                            onClick={() =>
                                                setWalletForm((prev) => ({
                                                    ...prev,
                                                    wallet_name:
                                                        preset.wallet_name,
                                                    currency: preset.currency,
                                                    network: preset.network,
                                                }))
                                            }
                                            className="rounded-full border bg-background px-2.5 py-1 text-xs font-medium transition-colors hover:border-primary hover:text-primary"
                                        >
                                            {preset.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid gap-3 md:grid-cols-3">
                                <div>
                                    <Label htmlFor="wallet_name">
                                        Billetera / Plataforma *
                                    </Label>
                                    <Input
                                        id="wallet_name"
                                        value={walletForm.wallet_name}
                                        onChange={(e) =>
                                            setWalletForm({
                                                ...walletForm,
                                                wallet_name: e.target.value,
                                            })
                                        }
                                        placeholder="MetaMask, Trust Wallet, Phantom, OKX..."
                                        required
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="wallet_currency">
                                        Criptomoneda / Token *
                                    </Label>
                                    <Input
                                        id="wallet_currency"
                                        value={walletForm.currency}
                                        onChange={(e) =>
                                            setWalletForm({
                                                ...walletForm,
                                                currency: e.target.value,
                                            })
                                        }
                                        placeholder="USDT, USDC, BTC, ETH, SOL..."
                                        required
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="wallet_network">
                                        Red / Network
                                    </Label>
                                    <Input
                                        id="wallet_network"
                                        value={walletForm.network}
                                        onChange={(e) =>
                                            setWalletForm({
                                                ...walletForm,
                                                network: e.target.value,
                                            })
                                        }
                                        placeholder="TRC20, ERC20, BEP20, Polygon, Solana..."
                                    />
                                </div>
                            </div>

                            <div className="grid gap-3 md:grid-cols-3">
                                <div className="md:col-span-2">
                                    <Label htmlFor="wallet_address">
                                        Dirección de la billetera *
                                    </Label>
                                    <Input
                                        id="wallet_address"
                                        value={walletForm.address}
                                        onChange={(e) =>
                                            setWalletForm({
                                                ...walletForm,
                                                address: e.target.value,
                                            })
                                        }
                                        placeholder="0x... / T... / bc1..."
                                        required
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="wallet_memo">
                                        Memo / Tag / ID (opcional)
                                    </Label>
                                    <Input
                                        id="wallet_memo"
                                        value={walletForm.pay_id}
                                        onChange={(e) =>
                                            setWalletForm({
                                                ...walletForm,
                                                pay_id: e.target.value,
                                            })
                                        }
                                        placeholder="Solo si la red requiere Memo/Tag"
                                    />
                                </div>
                            </div>

                            <div className="grid gap-3 md:grid-cols-3">
                                <div>
                                    <Label htmlFor="wallet_label">
                                        Alias / Etiqueta (opcional)
                                    </Label>
                                    <Input
                                        id="wallet_label"
                                        value={walletForm.holder_label}
                                        onChange={(e) =>
                                            setWalletForm({
                                                ...walletForm,
                                                holder_label: e.target.value,
                                            })
                                        }
                                        placeholder="Ej: Billetera Principal"
                                    />
                                </div>
                                <div className="md:col-span-2">
                                    <Label htmlFor="wallet_notes">
                                        Notas / Instrucciones (opcional)
                                    </Label>
                                    <Input
                                        id="wallet_notes"
                                        value={walletForm.notes}
                                        onChange={(e) =>
                                            setWalletForm({
                                                ...walletForm,
                                                notes: e.target.value,
                                            })
                                        }
                                        placeholder="Ej: Verificar que la red seleccionada sea TRC20 antes de enviar"
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex flex-wrap items-center gap-3">
                                    <input
                                        ref={walletQrInputRef}
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        className="hidden"
                                        onChange={handleWalletQrFile}
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            walletQrInputRef.current?.click()
                                        }
                                    >
                                        <QrCode className="mr-1.5 h-3.5 w-3.5" />
                                        {walletQrPreview
                                            ? 'Cambiar QR opcional'
                                            : 'Subir QR opcional'}
                                    </Button>
                                    {walletQrPreview && (
                                        <>
                                            <img
                                                src={walletQrPreview}
                                                alt="Preview QR billetera"
                                                className="h-10 w-10 rounded border object-contain"
                                            />
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive"
                                                onClick={() => {
                                                    setWalletQrFile(null);
                                                    setWalletQrPreview(null);
                                                    setRemoveWalletQr(true);
                                                }}
                                            >
                                                Quitar QR
                                            </Button>
                                        </>
                                    )}
                                    <div className="flex items-center gap-2">
                                        <Switch
                                            id="wallet_active"
                                            checked={walletForm.is_active}
                                            onCheckedChange={(checked) =>
                                                setWalletForm({
                                                    ...walletForm,
                                                    is_active: checked,
                                                })
                                            }
                                        />
                                        <Label htmlFor="wallet_active">
                                            Activa en tienda
                                        </Label>
                                    </div>
                                </div>

                                <div className="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setWalletFormOpen(false)}
                                    >
                                        Cancelar
                                    </Button>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={savingWallet}
                                    >
                                        <Save className="mr-1.5 h-4 w-4" />
                                        {savingWallet
                                            ? 'Guardando...'
                                            : 'Guardar billetera'}
                                    </Button>
                                </div>
                            </div>
                        </form>
                    )}

                    {cryptoWallets.length === 0 ? (
                        <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No has registrado billeteras cripto adicionales.
                            Agrega direcciones de USDT, BTC, ETH, SOL, MetaMask,
                            Trust Wallet, Phantom u otras.
                        </div>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-2">
                            {cryptoWallets.map((wallet) => (
                                <div
                                    key={wallet.id}
                                    className="flex flex-col justify-between rounded-lg border bg-background p-4"
                                >
                                    <div className="flex gap-3">
                                        {wallet.qr_url && (
                                            <img
                                                src={wallet.qr_url}
                                                alt={`QR ${wallet.currency}`}
                                                className="h-16 w-16 shrink-0 rounded-md border object-contain"
                                            />
                                        )}
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-semibold">
                                                        {wallet.wallet_name}
                                                    </span>
                                                    <Badge variant="secondary">
                                                        {wallet.currency}
                                                    </Badge>
                                                    {wallet.network && (
                                                        <Badge variant="outline">
                                                            {wallet.network}
                                                        </Badge>
                                                    )}
                                                </div>
                                                <Switch
                                                    checked={wallet.is_active}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        toggleWalletActive(
                                                            wallet,
                                                            checked,
                                                        )
                                                    }
                                                    aria-label={`Activar ${wallet.wallet_name}`}
                                                />
                                            </div>
                                            {wallet.address && (
                                                <p className="font-mono text-xs break-all text-foreground">
                                                    {wallet.address}
                                                </p>
                                            )}
                                            {wallet.pay_id && (
                                                <p className="text-xs text-muted-foreground">
                                                    Memo / Tag: {wallet.pay_id}
                                                </p>
                                            )}
                                            {wallet.holder_label && (
                                                <p className="text-xs text-muted-foreground">
                                                    Alias: {wallet.holder_label}
                                                </p>
                                            )}
                                            {wallet.notes && (
                                                <p className="text-xs text-muted-foreground">
                                                    {wallet.notes}
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    <div className="mt-3 flex items-center justify-end gap-1 border-t pt-2">
                                        {wallet.address && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    copyText(
                                                        wallet.address!,
                                                        'Dirección cripto',
                                                    )
                                                }
                                            >
                                                <Copy className="mr-1 h-3.5 w-3.5" />
                                                Copiar dirección
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                openEditWalletForm(wallet)
                                            }
                                        >
                                            <Edit2 className="mr-1 h-3.5 w-3.5" />
                                            Editar
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            className="text-destructive hover:text-destructive"
                                            onClick={() =>
                                                deleteWallet(wallet.id)
                                            }
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
