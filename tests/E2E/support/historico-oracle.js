// Independent integer-cent oracle: no imports from production financial code.
export const days = (a, b) => Math.round((Date.parse(b + "T00:00:00Z") - Date.parse(a + "T00:00:00Z")) / 86400000);
export const addDays = (date, n) => new Date(Date.parse(date + "T00:00:00Z") + n * 86400000).toISOString().slice(0, 10);
export const month = (date, n) => { const d = new Date(date + "T00:00:00Z"); d.setUTCMonth(d.getUTCMonth() + n); return d.toISOString().slice(0, 10); };
export const cash = (cents) => (Number(cents) / 100).toFixed(2);
const rounded = (numerador) => (BigInt(numerador) + 18000n) / 36000n;

export function oracle(fixture, policy, reversado) {
    const [v1, v2] = [month(fixture.fecha, 1), month(fixture.fecha, 2)];
    if (policy === "periodicos") {
        const remanente = 800 * days(fixture.fecha, v1) - (reversado ? 10000 : 15000);
        const segundo = 800 * days(v1, v2);
        const mora1 = rounded(BigInt(remanente) * 36n * BigInt(Math.max(0, days(v1, fixture.hoy) - 3)));
        const mora2 = rounded(BigInt(segundo) * 36n * BigInt(Math.max(0, days(v2, fixture.hoy) - 3)));
        // An installment due today is payable, but becomes overdue tomorrow.
        const vencido = (v1 < fixture.hoy ? remanente : 0) + (v2 < fixture.hoy ? segundo : 0);
        return { capital_insoluto: "12000.00", capital_vencido: "0.00", interes_vencido: cash(vencido),
            interes_no_exigible: cash(800 * days(v2, fixture.hoy)), exigible: cash(BigInt(remanente + segundo) + mora1 + mora2) };
    }
    const numerador = 1200000n * 24n * 15n + (reversado
        ? 888000n * 24n * BigInt(days(addDays(fixture.fecha, 15), fixture.hoy))
        : 888000n * 24n + 788000n * 24n * BigInt(days(addDays(fixture.fecha, 16), fixture.hoy)));
    return { capital_insoluto: reversado ? "8880.00" : "7880.00", capital_vencido: "0.00", interes_vencido: "0.00",
        interes_no_exigible: cash(rounded(numerador)), exigible: "0.00", dias_atraso: 0 };
}
