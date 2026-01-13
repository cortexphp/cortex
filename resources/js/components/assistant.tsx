import { AssistantRuntimeProvider, makeAssistantTool } from "@assistant-ui/react";
import {
  useChatRuntime,
  AssistantChatTransport,
} from "@assistant-ui/react-ai-sdk";
// import { useAgUiRuntime } from "@assistant-ui/react-ag-ui";
// import { HttpAgent } from "@ag-ui/client";
import { Thread } from "./assistant-ui/thread";
import {
  SidebarInset,
  SidebarProvider,
//   SidebarTrigger,
} from "@/components/ui/sidebar";
// import { ThreadListSidebar } from "@/components/assistant-ui/threadlist-sidebar";
import { WeatherCard } from "./assistant-ui/weather-card";
// import { Separator } from "@/components/ui/separator";
// import {
//   Breadcrumb,
//   BreadcrumbItem,
//   BreadcrumbLink,
//   BreadcrumbList,
//   BreadcrumbPage,
//   BreadcrumbSeparator,
// } from "@/components/ui/breadcrumb";
// import { z } from "zod";

export const Assistant = () => {
  const runtime = useChatRuntime({
    transport: new AssistantChatTransport({
      api: "http://127.0.0.1:8000/cortex/agents/generic/stream?protocol=vercel",
    }),
    id: crypto.randomUUID(),
  });

  // const runtime = useAgUiRuntime({
  //   agent: new HttpAgent({
  //     url: "http://127.0.0.1:8000/cortex/agui",
  //   }),
  //   showThinking: true,
  // });

  const WeatherToolUI = makeAssistantTool({
    toolName: "get_weather",
    render: ({ args, result, status }) => {
      if (status.type === "running") {
        return (
          <div className="flex items-center gap-2">
            <span>Checking weather in {args.location as string}...</span>
          </div>
        );
      }

      if (status.type === "incomplete" && status.reason === "error") {
        return (
          <div className="text-red-500">
            Failed to get weather for {args.location as string}
          </div>
        );
      }

      let weatherResult: Record<string, any> | undefined = undefined;

      if (typeof result === "string") {
        weatherResult = JSON.parse(result) as Record<string, any>;
      }

      return (
        <WeatherCard
          temperature={typeof weatherResult?.temperature === 'number' ? weatherResult?.temperature : undefined}
          feelsLike={typeof weatherResult?.feels_like === 'number' ? weatherResult?.feels_like : undefined}
          humidity={typeof weatherResult?.humidity === 'number' ? weatherResult?.humidity : undefined}
          windSpeed={typeof weatherResult?.wind_speed === 'number' ? weatherResult?.wind_speed : undefined}
          windGusts={typeof weatherResult?.wind_gusts === 'number' ? weatherResult?.wind_gusts : undefined}
          conditions={typeof weatherResult?.conditions === 'string' ? weatherResult?.conditions : undefined}
          location={typeof weatherResult?.location === 'string' ? weatherResult?.location : undefined}
          temperatureUnit={typeof weatherResult?.temperature_unit === 'string' ? weatherResult?.temperature_unit : undefined}
          windSpeedUnit={typeof weatherResult?.wind_speed_unit === 'string' ? weatherResult?.wind_speed_unit : undefined}
          conditionsCode={typeof weatherResult?.conditions_code === 'number' ? weatherResult?.conditions_code : undefined}
          time={typeof weatherResult?.time === 'string' ? weatherResult?.time : undefined}
        />
      );
    },
  });

  return (
    <AssistantRuntimeProvider runtime={runtime}>
      <WeatherToolUI />
      <SidebarProvider>
        <div className="flex h-dvh w-full pr-0.5">
          {/* <ThreadListSidebar /> */}
          <SidebarInset>
            {/* <header className="flex h-16 shrink-0 items-center gap-2 border-b px-4">
              <SidebarTrigger />
              <Separator orientation="vertical" className="mr-2 h-4" />
              <Breadcrumb>
                <BreadcrumbList>
                  <BreadcrumbItem className="hidden md:block">
                    <BreadcrumbLink
                      href="https://www.assistant-ui.com/docs/getting-started"
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      Build Your Own ChatGPT UX
                    </BreadcrumbLink>
                  </BreadcrumbItem>
                  <BreadcrumbSeparator className="hidden md:block" />
                  <BreadcrumbItem>
                    <BreadcrumbPage>Starter Template</BreadcrumbPage>
                  </BreadcrumbItem>
                </BreadcrumbList>
              </Breadcrumb>
            </header> */}
            <div className="flex-1 overflow-hidden">
              <Thread />
            </div>
          </SidebarInset>
        </div>
      </SidebarProvider>
    </AssistantRuntimeProvider>
  );
};
