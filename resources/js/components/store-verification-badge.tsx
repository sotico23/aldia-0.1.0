import { BadgeCheck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

export const storeVerificationLabels = {
    in_person: 'En persona',
    video_call: 'Por videollamada',
} as const;

export type StoreVerificationMethod = keyof typeof storeVerificationLabels;

export function StoreVerificationBadge({ method }: { method: StoreVerificationMethod }) {
    return (
        <Badge variant="secondary" className="h-auto max-w-full gap-1 whitespace-normal text-emerald-700 dark:text-emerald-300">
            <BadgeCheck aria-hidden="true" className="size-4 shrink-0" />
            Tienda verificada {storeVerificationLabels[method].toLowerCase()}
        </Badge>
    );
}
