import { beforeEach, describe, expect, it, vi } from "vitest";
const { handlers, notify, remove } = vi.hoisted(() => ({
    handlers: {} as Record<string, (event: any) => void>,
    notify: { success: vi.fn(), warning: vi.fn(), error: vi.fn(), info: vi.fn() },
    remove: vi.fn(),
}));
vi.mock("@inertiajs/vue3", () => ({
    router: {
        on: vi.fn((name: string, callback: (event: any) => void) => {
            handlers[name] = callback;
            return remove;
        }),
    },
}));
vi.mock("vue-sonner", () => ({ toast: notify }));
import { initializeFlashToast } from "./flashToast";
describe("application notifications", () => {
    beforeEach(() => {
        vi.clearAllMocks();
        initializeFlashToast();
    });
    it("shows explicit success flash once without converting ordinary navigation into success", () => {
        handlers.flash({
            detail: { flash: { toast: { type: "success", message: "Lead assigned." } } },
        });
        expect(notify.success).toHaveBeenCalledTimes(1);
        expect(notify.success).toHaveBeenCalledWith(
            "Done successfully",
            expect.objectContaining({ description: "Lead assigned." }),
        );
        handlers.flash({ detail: { flash: {} } });
        expect(notify.success).toHaveBeenCalledTimes(1);
    });
    it("summarizes validation errors without cancelling form handling", () => {
        handlers.error({ detail: { errors: { email: "The email is already taken." } } });
        expect(notify.warning).toHaveBeenCalledWith(
            "Please check your details",
            expect.objectContaining({ description: "The email is already taken." }),
        );
    });
    it("handles permissions and server failures without exposing response internals", () => {
        const preventDefault = vi.fn();
        handlers.httpException({ detail: { response: { status: 403 } }, preventDefault });
        expect(preventDefault).toHaveBeenCalled();
        expect(notify.error).toHaveBeenCalledWith(
            "Unable to complete the action",
            expect.objectContaining({
                description: "Your account does not have permission to perform this action.",
            }),
        );
        handlers.httpException({
            detail: { response: { status: 500, data: "secret stack trace" } },
            preventDefault,
        });
        expect(notify.error).toHaveBeenLastCalledWith(
            "Unable to complete the action",
            expect.objectContaining({
                description: "The server could not complete the request. Please try again shortly.",
            }),
        );
    });
    it("warns about uncertain network results and removes event listeners", () => {
        handlers.networkError({});
        expect(notify.error).toHaveBeenCalledWith("Connection interrupted", expect.any(Object));
        const dispose = initializeFlashToast();
        dispose();
        expect(remove).toHaveBeenCalledTimes(4);
    });
});
