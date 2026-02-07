import { AssistantRuntimeProvider } from "@assistant-ui/react";
import { useChatRuntime, AssistantChatTransport } from "@assistant-ui/react-ai-sdk";
import { Thread } from "@/components/assistant-ui/thread";
import { ThreadList } from "@/components/assistant-ui/thread-list";
import { WeatherToolUI } from "@/components/tools/weather-tool";
import api from "@/routes/cortex/api";
// import { Card, CardContent, CardHeader, CardTitle } from "./ui/card";

export const Assistant = ({ agent }: { agent: string }) => {
    const runtime = useChatRuntime({
        id: crypto.randomUUID(),
        transport: new AssistantChatTransport({
            api: api.agents.stream.url(
                { agent },
                { mergeQuery: { protocol: "vercel" } },
            ),
        }),
    });

    return (
        <AssistantRuntimeProvider runtime={runtime}>
            <WeatherToolUI />
            <div className="flex h-svh flex-row justify-items-start">
                {/* <div className="w-96 m-4">
                    <ThreadList />
                </div> */}
                <div className="flex h-[calc(100vh-64px)] w-full flex-col overflow-hidden">
                    <Thread />
                </div>
                {/* <div className="w-96 m-4">
                    <Card className="h-full bg-muted border-none">
                        <CardHeader>
                            <CardTitle>Agent Metadata</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <pre>{JSON.stringify(agent, null, 2)}</pre>
                        </CardContent>
                    </Card>
                </div> */}
            </div>
        </AssistantRuntimeProvider>
    );
};
