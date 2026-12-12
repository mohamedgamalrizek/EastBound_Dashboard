import { describe, expect, it } from "vitest";
import { reactive } from "vue";
import { copyTripProgram } from "./tripProgram";

describe("trip program form initialization", () => {
    it("copies reactive Inertia data without a DataCloneError or mutating props", () => {
        const trip = reactive({ program: [{ name: "Cairo hotel", rooms: [{ type: "Double" }] }] });
        const editable = copyTripProgram(trip.program);
        editable[0].name = "Updated hotel";
        editable[0].rooms[0].type = "Triple";
        expect(trip.program[0].name).toBe("Cairo hotel");
        expect(trip.program[0].rooms[0].type).toBe("Double");
    });
    it("opens a new lead with no program", () => {
        expect(copyTripProgram(null)).toEqual([]);
        expect(copyTripProgram(undefined)).toEqual([]);
    });
});
