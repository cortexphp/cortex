import { Head } from '@inertiajs/react';
import { Assistant } from '@/components/assistant';
import AppLayout from '@/layouts/app-layout';
import agents from '@/routes/cortex/agents';
import { type BreadcrumbItem } from '@/types';
import { type Agent } from '@/types/agents';

export default function AgentsShow({ agent }: { agent: Agent }) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Agents',
            href: agents.index.url(),
        },
        {
            title: agent.name || agent.id,
            href: agents.show.url({ agent: agent.id }),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={agent.name || agent.id} />
            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-hidden rounded-xl">
                <Assistant agent={agent.id} />
            </div>
        </AppLayout>
    );
}
