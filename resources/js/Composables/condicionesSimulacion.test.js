import { expect, test } from "vitest";
import { condicionesSimulacion } from "./condicionesSimulacion";

test("conserva cero y precisión sin enviar campos vacíos", () => {
    expect(condicionesSimulacion(3, { 7: "0", 8: "", tasa_ordinaria_anual: "1,00000001" })).toEqual({
        version_id: 3,
        comisiones: [{ id: 7, importe: "0" }],
        tasa_ordinaria_anual: "1.00000001",
    });
});
