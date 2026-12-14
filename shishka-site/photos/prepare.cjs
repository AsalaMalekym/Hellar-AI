// Produce local, metadata-free WebP thumbnails for editorial review.
const sharp = require('sharp');
const fs = require('node:fs');
const links = Object.entries(require('./sources.json'));
fs.mkdirSync('thumbnails', {recursive:true});
async function worker() {
  while (links.length) {
    const [name, url] = links.shift();
    try {
      if (!/^[a-z]+-[0-9]+$/.test(name) || !url.startsWith('https://')) throw Error('invalid photo');
      const resp = await fetch(url,{signal:AbortSignal.timeout(14000),redirect:'error'});
      if (!resp.ok || !/^image\/(png|avif|jpeg|webp)/i.test(resp.headers.get('content-type'))) throw Error('not a photo '+resp.status);
      const data = await resp.arrayBuffer();
      if(data.byteLength>9000000) throw Error('oversize');
      const img = sharp(Buffer.from(data),{limitInputPixels:18000000});
      const meta=await img.metadata();
      if (!['png','webp','jpeg','heif'].includes(meta.format) || Math.min(meta.width,meta.height)<120) throw Error('unsupported');
      await img.rotate().resize(360,360,{fit:'inside',withoutEnlargement:true}).webp({quality:86}).toFile('thumbnails/'+name+'.webp');
      console.log(name, meta.width, meta.height);
    } catch (e) { console.log('Skipped',name,e.message); }
  }
}
Promise.all(Array.from({length:6},worker));
