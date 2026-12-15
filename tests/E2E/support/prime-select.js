import { expect } from "@playwright/test";

export async function selectPrime(page, name, option) {
    const control = page.getByRole("combobox", { name, exact: true });
    await control.scrollIntoViewIfNeeded();
    await control.click();
    await expect(control).toHaveAttribute("aria-expanded", "true");
    const listbox = page.locator(
        `[id="${await control.getAttribute("aria-controls")}"]`,
    );
    const overlay = listbox.locator(
        "xpath=ancestor::*[@data-pc-section='overlay'][1]",
    );
    await expect(overlay).toBeVisible();
    await expect(overlay).not.toHaveClass(/p-connected-overlay-enter/);
    await listbox.getByRole("option", { name: option, exact: true }).click();
    await expect(control).toHaveAttribute("aria-expanded", "false");
}

export async function confirmPrime(page, header) {
    const dialog = page.getByRole("alertdialog", { name: header, exact: true });
    await expect(dialog).toBeVisible();
    await dialog
        .getByRole("button", { name: "Confirmar", exact: true })
        .click();
    await expect(dialog).toBeHidden();
}
