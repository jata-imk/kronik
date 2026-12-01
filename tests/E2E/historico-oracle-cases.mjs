import assert from "node:assert/strict";
import { test } from "node:test";
import { oracle } from "./support/historico-oracle.js";

for (const [nombre, fixture, reversado, esperado] of [
    ["lo exigible hoy aún no está vencido", { fecha: "2026-10-01", hoy: "2026-12-01" }, false,
        { interes_vencido: "98.00", interes_no_exigible: "0.00", exigible: "340.65" }],
    ["al día siguiente la segunda cuota ya está vencida", { fecha: "2026-10-01", hoy: "2026-12-02" }, false,
        { interes_vencido: "338.00", interes_no_exigible: "8.00", exigible: "340.74" }],
    ["el reverso mantiene separada la cuota exigible hoy", { fecha: "2026-10-01", hoy: "2026-12-01" }, true,
        { interes_vencido: "148.00", interes_no_exigible: "0.00", exigible: "392.00" }],
    ["conserva el caso anterior al cambio de mes", { fecha: "2026-09-01", hoy: "2026-11-30" }, false,
        { interes_vencido: "338.00", interes_no_exigible: "232.00", exigible: "349.58" }],
]) {
    test(nombre, () => {
        const resultado = oracle(fixture, "periodicos", reversado);
        for (const [campo, valor] of Object.entries(esperado)) assert.equal(resultado[campo], valor, campo);
        assert.equal(resultado.capital_insoluto, "12000.00");
        assert.equal(resultado.capital_vencido, "0.00");
    });
}
