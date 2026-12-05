import { Link } from '@inertiajs/react';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/integraciones-api';

export interface SavedPaymentIntegration {
    identifier: string;
    display_name: string | null;
    environment: string;
    is_active: boolean;
}

interface Props {
    provider: string;
    integration: SavedPaymentIntegration | null;
    useSavedIntegration: boolean;
    onChange: (useSavedIntegration: boolean) => void;
    disabled: boolean;
}

export default function PaymentCredentialSource({
    provider,
    integration,
    useSavedIntegration,
    onChange,
    disabled,
}: Props) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="payment-credential-source">
                Origen de las credenciales
            </Label>
            <Select
                value={useSavedIntegration ? 'saved' : 'manual'}
                onValueChange={(value) => onChange(value === 'saved')}
                disabled={disabled}
            >
                <SelectTrigger
                    id="payment-credential-source"
                    className="w-full"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="manual">Configuración manual</SelectItem>
                    <SelectItem value="saved" disabled={!integration}>
                        {integration?.display_name ?? provider} ·{' '}
                        {integration
                            ? 'Integración guardada'
                            : 'Sin integración guardada'}
                    </SelectItem>
                </SelectContent>
            </Select>
            {!integration && (
                <p className="text-sm text-muted-foreground">
                    Puedes guardar las claves en{' '}
                    <Link href={index()} className="underline">
                        Conexiones API
                    </Link>
                    .
                </p>
            )}
        </div>
    );
}
