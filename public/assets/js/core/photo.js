// Kompres foto di perangkat sebelum masuk antrian (DT-05): sisi terpanjang 1600 px, target ±300 KB, JPEG.
// Digambar ulang lewat canvas, sehingga EXIF (termasuk koordinat GPS di foto) ikut terbuang.
export async function compressPhoto(file, maxSide = 1600, targetBytes = 300 * 1024) {
  const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
  const scale = Math.min(1, maxSide / Math.max(bmp.width, bmp.height));
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(bmp.width * scale);
  canvas.height = Math.round(bmp.height * scale);
  canvas.getContext('2d').drawImage(bmp, 0, 0, canvas.width, canvas.height);
  bmp.close();
  let quality = 0.82;
  let blob;
  do {
    blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', quality));
    quality -= 0.12;
  } while (blob.size > targetBytes && quality > 0.4);
  return blob;
}
