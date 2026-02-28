import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import AppLayout from "@/layouts/app-layout";
import cortex from "@/routes/cortex";
import { type BreadcrumbItem } from "@/types";
import { Head, Link } from "@inertiajs/react";
import { Bot } from "lucide-react";
import { type Agent } from "@/types/agents";

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: "Agents",
        href: cortex.agents.index.url(),
    },
];

export default function AgentsIndex({ agents }: { agents: Agent[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Agents" />
            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-auto rounded-xl p-4">
                {agents.length === 0 ? (
                    <Card>
                        <CardContent className="flex min-h-[400px] flex-col items-center justify-center gap-4">
                            <Bot className="text-muted-foreground size-16" />
                            <div className="text-center">
                                <CardTitle className="mb-2">
                                    No agents found
                                </CardTitle>
                                <CardDescription>
                                    Register agents in your application to see
                                    them here.
                                </CardDescription>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {agents.map((agent) => (
                            <Link
                                key={agent.id}
                                href={cortex.agents.show.url({
                                    agent: agent.id,
                                })}
                                className="group"
                            >
                                <Card className="transition-all hover:shadow-md hover:border-primary/50">
                                    <CardHeader>
                                        <div className="flex items-start justify-between gap-4">
                                            <div className="flex items-center gap-3">
                                                <div className="bg-primary/10 text-primary flex size-10 items-center justify-center rounded-lg">
                                                    <Bot className="size-5" />
                                                </div>
                                                <div className="flex-1">
                                                    <CardTitle className="group-hover:text-primary transition-colors">
                                                        {agent.name || agent.id}
                                                    </CardTitle>
                                                    <CardDescription
                                                        className="mt-1 overflow-hidden line-clamp-1"
                                                        title={
                                                            agent.description ||
                                                            "No description available"
                                                        }
                                                    >
                                                        {agent.description ||
                                                            "No description available"}
                                                    </CardDescription>
                                                </div>
                                            </div>
                                        </div>
                                    </CardHeader>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
