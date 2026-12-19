import { deflateSync } from 'node:zlib';
import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

/** PNG colorido de 800×600, para a foto ter o que recortar. */
function png(width = 800, height = 600) {
  const crcTable = Array.from({ length: 256 }, (_, n) => {
    let c = n;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    return c >>> 0;
  });
  const crc = (bytes: Buffer) => {
    let c = 0xffffffff;
    for (const byte of bytes) c = crcTable[(c ^ byte) & 0xff]! ^ (c >>> 8);
    return (c ^ 0xffffffff) >>> 0;
  };
  const chunk = (type: string, data: Buffer) => {
    const body = Buffer.concat([Buffer.from(type), data]);
    const length = Buffer.alloc(4);
    length.writeUInt32BE(data.length);
    const sum = Buffer.alloc(4);
    sum.writeUInt32BE(crc(body));
    return Buffer.concat([length, body, sum]);
  };
  const header = Buffer.alloc(13);
  header.writeUInt32BE(width, 0);
  header.writeUInt32BE(height, 4);
  header.set([8, 2, 0, 0, 0], 8);
  const rows = Buffer.alloc((width * 3 + 1) * height);
  for (let y = 0; y < height; y++)
    for (let x = 0; x < width; x++)
      rows.set([x % 256, y % 256, 120], y * (width * 3 + 1) + 1 + x * 3);
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk('IHDR', header),
    chunk('IDAT', deflateSync(rows)),
    chunk('IEND', Buffer.alloc(0)),
  ]);
}

test('foto de perfil: escolher, recortar, salvar e remover', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  await page.goto('/configuracoes/conta');
  await page.getByRole('button', { name: 'Adicionar foto' }).click();
  const dialog = page.getByRole('dialog', { name: 'Foto de perfil' });
  await dialog
    .getByLabel('Escolher foto')
    .setInputFiles({ name: 'foto.png', mimeType: 'image/png', buffer: png() });

  // Ajusta o recorte pelo teclado e pelo zoom.
  const frame = dialog.getByRole('img', { name: /Recorte da foto/ });
  await frame.focus();
  await page.keyboard.press('ArrowLeft');
  await page.keyboard.press('+');
  await dialog.getByRole('button', { name: 'Salvar foto' }).click();
  await expect(page.getByText('Foto atualizada.')).toBeVisible();
  await expect(dialog).toBeHidden();

  // A foto nova aparece na hora no menu lateral e continua depois de recarregar.
  const photo = page.locator('img[src*="/api/v1/public/avatars/"]');
  await expect(photo.first()).toBeVisible();
  await page.reload();
  await expect(photo.first()).toBeVisible();
  // Visível não quer dizer carregada: espera a imagem chegar antes de medir.
  await expect
    .poll(() => photo.first().evaluate((img: HTMLImageElement) => img.naturalWidth))
    .toBe(512);

  await page.getByRole('button', { name: 'Trocar foto' }).click();
  await dialog.getByRole('button', { name: 'Remover foto' }).click();
  await expect(page.getByText('Foto removida.')).toBeVisible();
  await expect(photo).toHaveCount(0);

  // No próprio perfil, clicar na foto abre a mesma janela.
  await page.goto('/perfil');
  await page.getByRole('button', { name: 'Adicionar foto de perfil' }).click();
  await expect(dialog).toBeVisible();
  await expect(dialog.getByText('Escolher foto', { exact: true })).toBeVisible();
});
