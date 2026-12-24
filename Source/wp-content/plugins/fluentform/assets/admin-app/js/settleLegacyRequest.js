function a(r,t,o){let e;const i=new Promise((s,n)=>{e=setTimeout(()=>n(new Error(o||"timeout")),t)});return Promise.race([r,i]).finally(()=>clearTimeout(e))}const m=3e4;export{m as R,a as r};
