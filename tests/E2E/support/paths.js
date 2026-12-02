import { resolve } from "node:path";
import { fileURLToPath } from "node:url";

export function fixturePath(name) {
    const storage = process.env.LARAVEL_STORAGE_PATH ?? fileURLToPath(new URL("../../../storage", import.meta.url));
    return resolve(storage, "framework/testing", name);
}
