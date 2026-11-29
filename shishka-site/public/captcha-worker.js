'use strict';
self.onmessage=async ({data})=>{
  try{
    const {salt,digest,max}=data;
    if(!/^[0-9a-f]{32}$/.test(salt)||!/^[0-9a-f]{64}$/.test(digest)||!Number.isInteger(max)||max<0||max>48000)throw Error();
    const target=Uint8Array.from(digest.match(/../g),part=>parseInt(part,16));
    const encoder=new TextEncoder();
    for(let start=0;start<=max;start+=64){
      const batch=Math.min(64,max-start+1);
      const hashes=await Promise.all(Array.from({length:batch},(_,i)=>crypto.subtle.digest('SHA-256',encoder.encode(salt+':'+(start+i)))));
      const found=hashes.findIndex(buffer=>new Uint8Array(buffer).every((byte,index)=>byte===target[index]));
      if(found!==-1){self.postMessage({salt,number:start+found});return;}
    }
  }catch{}
  self.postMessage(null);
};
