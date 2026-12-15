export async function closeContext(context, originalError, timeout = 15_000) {
    let timer;
    try {
        await Promise.race([context.close(), new Promise((_, reject) => {
            timer = setTimeout(() => reject(new Error("El contexto del navegador no cerró dentro de 15 segundos.")), timeout);
        })]);
    } catch (error) {
        if (!originalError) throw error;
        console.error(`Error adicional al cerrar el navegador: ${error.message}`);
    } finally {
        clearTimeout(timer);
    }
}
