import { router } from "@inertiajs/vue3";
import { toast } from "vue-sonner";
import type { FlashToast } from "@/types/ui";

export function initializeFlashToast(): () => void {
    const titles = {
        success: "Done successfully",
        error: "Unable to complete the action",
        warning: "Please check your details",
        info: "Information",
    };
    const removers = [
        router.on("flash", (event) => {
            const data = event.detail.flash?.toast as FlashToast | undefined;
            if (!data || !Object.hasOwn(titles, data.type) || typeof data.message !== "string")
                return;
            toast[data.type](titles[data.type], {
                description: data.message,
                duration: data.type === "error" ? 8000 : 5000,
            });
        }),
        router.on("error", (event) => {
            const first = Object.values(event.detail.errors).find(
                (value) => typeof value === "string",
            );
            toast.warning(titles.warning, {
                description:
                    typeof first === "string"
                        ? first
                        : "Review the highlighted fields and try again.",
                id: "flow-validation",
                duration: 7000,
            });
        }),
        router.on("httpException", (event) => {
            const status = event.detail.response.status;
            const messages: Record<number, string> = {
                401: "Please sign in to continue.",
                403: "Your account does not have permission to perform this action.",
                404: "This record is unavailable or you do not have access to it.",
                409: "This record has already changed. Refresh the page before trying again.",
                413: "The uploaded file is too large.",
                419: "Your session has expired. Refresh the page and sign in again.",
                422: "Review the entered details and try again.",
                429: "Too many requests. Please wait a moment before trying again.",
            };
            if (messages[status] || status >= 500) {
                event.preventDefault();
                toast.error(titles.error, {
                    description:
                        messages[status] ||
                        "The server could not complete the request. Please try again shortly.",
                    id: "flow-http-error",
                    duration: 9000,
                });
            }
        }),
        router.on("networkError", () => {
            toast.error("Connection interrupted", {
                description:
                    "We could not confirm the result. Check your connection and refresh before repeating the action.",
                id: "flow-network-error",
                duration: 10000,
            });
        }),
    ];
    return () => removers.forEach((remove) => remove());
}
