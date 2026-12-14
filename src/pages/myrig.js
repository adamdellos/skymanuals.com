// My Rig: remembers the reader's gear on this device (localStorage), shows the matching
// manuals and service bulletins, and works out when the reserve repack is due.
(function(){
  var D=JSON.parse(document.getElementById("rigdata").textContent);
  var K="sm-rig", KS="sm-rig-seen", PARTS=["container","main","reserve","aad","altimeter"];
  var NAMES={container:"Container",main:"Main canopy",reserve:"Reserve canopy",aad:"AAD",altimeter:"Altimeter"};
  var REPACK_DAYS=180;
  var sels={}, dateIn=document.getElementById("rp-date"), rpOut=document.getElementById("rp-out"), out=document.getElementById("rig-out");
  document.querySelectorAll("#myrig select").forEach(function(s){ sels[s.getAttribute("data-part")]=s; });
  // Under each maker: a model box (with that maker's models suggested) and, for "Other", a box for the name.
  function box(p,k){ return document.getElementById("rig-"+k+"-"+p); }
  function syncBoxes(p){
    var o=sels[p].options[sels[p].selectedIndex], v=sels[p].value, mo=box(p,"model"), ot=box(p,"other");
    if(ot) ot.classList.toggle("on",v==="other");
    if(mo){ mo.classList.toggle("off",!v||v==="other"); var dl=o&&o.getAttribute("data-dl"); if(dl) mo.setAttribute("list",dl); else mo.removeAttribute("list"); }
  }
  function extras(p,st){ ["model","other"].forEach(function(k){ var b=box(p,k); if(b) b.value=st[p+"_"+k]||""; }); syncBoxes(p); }
  document.getElementById("myrig").classList.add("on");
  var pick=document.getElementById("rigpick"); if(pick) pick.classList.add("on");

  function load(){ try{ return JSON.parse(localStorage.getItem(K))||{}; }catch(e){ return {}; } }
  function save(st){ try{ localStorage.setItem(K, JSON.stringify(st)); }catch(e){} }
  // "new since your last visit": remember the previous visit date, then move it to today
  var seen=null; try{ seen=localStorage.getItem(KS); localStorage.setItem(KS, new Date().toISOString().slice(0,10)); }catch(e){}

  // a shared link (#rig=container:id,aad:id,...) fills in the gear
  var st=load();
  var m=location.hash.match(/^#rig=([^&]+)/);
  if(m){
    st={rp:st.rp||""};
    decodeURIComponent(m[1]).split(",").forEach(function(kv){ var i=kv.indexOf(":"), k=kv.slice(0,i), v=kv.slice(i+1); try{ v=decodeURIComponent(v); }catch(e){} if(PARTS.indexOf(k.replace(/_(model|other)$/,""))>-1) st[k]=v; });
    save(st);
    history.replaceState(null,"",location.pathname+location.search+"#myrig");
  }
  PARTS.forEach(function(p){ if(st[p]) sels[p].value=st[p]; if(sels[p].value!==st[p]) sels[p].value=""; extras(p,st); });
  if(st.rp) dateIn.value=st.rp;

  function esc(t){ return String(t).replace(/[&<>"']/g,function(c){ return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]; }); }
  function opt(p){ var v=sels[p].value; return D.opts[p].filter(function(o){ return o.id===v; })[0]; }
  function parseDay(s){ var a=s.split("-"); return new Date(+a[0], a[1]-1, +a[2]); }
  function fmt(d){ return d.toLocaleDateString(undefined,{weekday:"short",year:"numeric",month:"long",day:"numeric"}); }
  function ymd(d){ return d.getFullYear()+String(d.getMonth()+1).padStart(2,"0")+String(d.getDate()).padStart(2,"0"); }
  function dueDate(){ if(!dateIn.value) return null; var d=parseDay(dateIn.value); d.setDate(d.getDate()+REPACK_DAYS); return d; }

  function viewer(h){ return "/viewer/?file="+encodeURIComponent("/"+h).replace(/%2F/g,"/"); }

  function renderRepack(){
    var due=dueDate(); var ics=document.getElementById("rig-ics");
    ics.classList.toggle("hide",!due);
    if(!due){ rpOut.className="rp-out"; rpOut.innerHTML=""; return; }
    var today=new Date(); today.setHours(0,0,0,0);
    var days=Math.round((due-today)/864e5);
    var cls="rp-out show"+(days<0?" over":days<=30?" warn":"");
    var line=days<0?"Overdue by "+(-days)+" day"+(days===-1?"":"s")+". Do not jump this rig until a rigger repacks the reserve."
            :days===0?"Due today.":days+" day"+(days===1?"":"s")+" left.";
    rpOut.className=cls;
    rpOut.innerHTML="Reserve repack due by<b>"+esc(fmt(due))+"</b>"+esc(line);
  }

  function renderGear(){
    var html="", docs=[], seenDoc={}, makersShown={};
    PARTS.forEach(function(p){
      var o=opt(p); if(!o) return;
      o.docs.forEach(function(d){ if(!seenDoc[d[1]]){ seenDoc[d[1]]=1; docs.push([NAMES[p],d[0],d[1]]); } });
    });
    if(docs.length){
      html+="<h3>Your manuals</h3><ul>";
      docs.forEach(function(d){
        html+='<li><span class="rk">'+esc(d[0])+'</span><br>'+esc(d[1])+'<br><a href="'+esc(viewer(d[2]))+'">Read it here</a> &middot; <a href="/'+esc(d[2])+'" download="">Download</a></li>';
      });
      html+="</ul>";
      var bl=[], notes=[];
      PARTS.forEach(function(p){
        var o=opt(p); if(!o) return;
        var mk=D.makers[o.maker], list=D.sb[o.maker]||[], hits=0;
        list.forEach(function(b){
          var hay=(b.t+" "+b.a+" "+b.id).toLowerCase();
          if(o.kw.some(function(k){ return hay.indexOf(k)>-1; })&&!(o.nx||[]).some(function(k){ return hay.indexOf(k)>-1; })){
            hits++;
            if(!bl.some(function(x){ return x.b===b; })) bl.push({b:b,p:p});
          }
        });
        if(!makersShown[o.maker]){
          makersShown[o.maker]=1;
          if(mk.none) notes.push(esc(mk.name)+" publishes no service bulletins.");
          else if(list.length) notes.push('<a href="/bulletins/#'+esc(mk.sb)+'">All '+list.length+" "+esc(mk.name)+" bulletins</a>");
        }
      });
      bl.sort(function(x,y){ return x.b.d<y.b.d?1:x.b.d>y.b.d?-1:0; });
      html+="<h3>Service bulletins that mention your gear ("+bl.length+")</h3><ul>";
      if(!bl.length) html+="<li>None found for these models. Your rigger can confirm by serial number.</li>";
      var SHOW=6, ya=new Date(); ya.setFullYear(ya.getFullYear()-1); var yearAgo=ya.toISOString().slice(0,10); // only last year's mandatory bulletins show red
      bl.forEach(function(x,i){
        var b=x.b, tags="";
        if(seen&&b.d&&b.d>seen) tags+='<span class="tg new">New</span>';
        if(b.ty==="mand") tags+=(!b.x&&b.d&&b.d>=yearAgo)?'<span class="tg mand">Mandatory</span>':'<span class="tg old">Mandatory in '+esc(String(b.d||"").slice(0,4))+'</span>'; else if(b.ty==="adv") tags+='<span class="tg adv">Advisory</span>';
        if(b.x) tags+='<span class="tg old">Superseded</span>';
        var t=b.u?'<a class="rt" href="'+esc(b.u)+'"'+(b.u.charAt(0)==="/"?"":' rel="noopener" target="_blank"')+">"+esc(b.t)+"</a>":'<span class="rt">'+esc(b.t)+"</span>";
        html+='<li class="'+(b.x?"sup":"")+(i>=SHOW&&!(seen&&b.d>seen)?" more":"")+'"><span class="rk">'+esc(b.dd)+" &middot; "+esc(NAMES[x.p])+"</span><br>"+t+tags
            +(b.a?'<span class="rmeta">Applies to: '+esc(b.a)+"</span>":"")+"</li>";
      });
      html+="</ul>";
      if(bl.length>SHOW) html+='<button type="button" class="rbtn ghost rmore" id="rig-more">Show all '+bl.length+" bulletins</button>";
      if(notes.length) html+='<p class="rig-note">'+notes.join(" &middot; ")+"</p>";
    }
    var bare=[]; PARTS.forEach(function(p){ var v=sels[p].value; if(v&&!opt(p)) bare.push(NAMES[p]+": "+(v==="other"?"your maker":v.slice(3))); });
    if(bare.length) html+='<p class="rig-note">No manuals in our library yet for '+esc(bare.join(", "))+'. We\'re adding more makers; your rigger can find the manual by maker and model.</p>';
    out.innerHTML=html; out.classList.remove("all");
    var more=document.getElementById("rig-more");
    if(more) more.addEventListener("click",function(){ out.classList.add("all"); more.remove(); });
    document.getElementById("rig-share").classList.toggle("hide",!docs.length);
    document.getElementById("rig-clear").classList.toggle("hide",!docs.length&&!dateIn.value);
  }

  function update(){
    var s={rp:dateIn.value};
    PARTS.forEach(function(p){ if(sels[p].value){ s[p]=sels[p].value; ["model","other"].forEach(function(k){ var b=box(p,k); if(b&&b.value.trim()&&!(k==="other"?sels[p].value!=="other":sels[p].value==="other")) s[p+"_"+k]=b.value.trim().slice(0,60); }); } syncBoxes(p); });
    save(s); renderRepack(); renderGear();
  }
  PARTS.forEach(function(p){ sels[p].addEventListener("change",function(){ update(); if(typeof gtag==="function") gtag("event","myrig_pick",{part:p,item:sels[p].value}); }); });
  dateIn.addEventListener("change",update);
  PARTS.forEach(function(p){ ["model","other"].forEach(function(k){ var b=box(p,k); if(b) b.addEventListener("change",update); }); });

  document.getElementById("rig-clear").addEventListener("click",function(){
    PARTS.forEach(function(p){ sels[p].value=""; extras(p,{}); }); dateIn.value=""; update();
  });

  document.getElementById("rig-share").addEventListener("click",function(){
    var bits=[], cur=load(); PARTS.forEach(function(p){ if(sels[p].value){ bits.push(p+":"+encodeURIComponent(sels[p].value)); ["model","other"].forEach(function(k){ if(cur[p+"_"+k]) bits.push(p+"_"+k+":"+encodeURIComponent(cur[p+"_"+k])); }); } });
    var url=location.origin+"/#rig="+encodeURIComponent(bits.join(","));
    var btn=this, done=function(){ btn.textContent="Link copied"; setTimeout(function(){ btn.innerHTML="&#128279; Copy link to my rig"; },2500); };
    if(navigator.share&&/Mobi|Android|iPhone/i.test(navigator.userAgent)){ navigator.share({title:"My rig on SkyManuals.com",url:url}).catch(function(){}); }
    else if(navigator.clipboard){ navigator.clipboard.writeText(url).then(done,function(){ prompt("Copy this link:",url); }); }
    else prompt("Copy this link:",url);
    if(typeof gtag==="function") gtag("event","myrig_share");
  });

  // Calendar file: an all-day event on the due date, with alerts 14 days and 1 day before.
  document.getElementById("rig-ics").addEventListener("click",function(){
    var due=dueDate(); if(!due) return;
    var end=new Date(due); end.setDate(end.getDate()+1);
    var stamp=new Date().toISOString().replace(/[-:]/g,"").replace(/\.\d+/,"");
    var ics=["BEGIN:VCALENDAR","VERSION:2.0","PRODID:-//SkyManuals.com//My Rig//EN","CALSCALE:GREGORIAN","METHOD:PUBLISH",
      "BEGIN:VEVENT","UID:repack-"+ymd(due)+"@skymanuals.com","DTSTAMP:"+stamp,
      "DTSTART;VALUE=DATE:"+ymd(due),"DTEND;VALUE=DATE:"+ymd(end),
      "SUMMARY:Reserve repack due","DESCRIPTION:Your reserve repack is due today (180 days since "+dateIn.value+"). Book your rigger. Manuals: https://skymanuals.com/#myrig",
      "BEGIN:VALARM","ACTION:DISPLAY","DESCRIPTION:Reserve repack due in 2 weeks","TRIGGER:-P14D","END:VALARM",
      "BEGIN:VALARM","ACTION:DISPLAY","DESCRIPTION:Reserve repack due tomorrow","TRIGGER:-P1D","END:VALARM",
      "END:VEVENT","END:VCALENDAR"].join("\r\n");
    var a=document.createElement("a");
    a.href=URL.createObjectURL(new Blob([ics],{type:"text/calendar"}));
    a.download="reserve-repack.ics"; document.body.appendChild(a); a.click();
    setTimeout(function(){ URL.revokeObjectURL(a.href); a.remove(); },1000);
    if(typeof gtag==="function") gtag("event","myrig_calendar");
  });

  // Email reminders: shown once a repack date is entered
  var rmForm=document.getElementById("rm-form"), rmMsg=document.getElementById("rm-msg"), rmGo=document.getElementById("rm-go");
  function rmShow(){ rmForm.classList.toggle("show",!!dateIn.value); }
  dateIn.addEventListener("change",rmShow);
  document.getElementById("rig-clear").addEventListener("click",rmShow);
  rmForm.addEventListener("submit",function(e){
    e.preventDefault();
    var name=document.getElementById("rm-name").value.trim(), email=document.getElementById("rm-email").value.trim();
    var say=function(t,ok){ rmMsg.textContent=t; rmMsg.className="rm-msg "+(ok?"ok":"err"); };
    if(!name) return say("Please enter your first name.");
    if(!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) return say("Please enter a valid email address.");
    if(!dateIn.value) return say("Enter your last reserve repack date above first.");
    var rig=[], parts={}, cur=load(); PARTS.forEach(function(p){ var v=sels[p].value; if(!v) return; var o=opt(p), t=o?o.label:v==="other"?(cur[p+"_other"]||"Other"):v.slice(3);
      if(cur[p+"_model"]&&t.toLowerCase().indexOf(cur[p+"_model"].toLowerCase())<0) t+=" "+cur[p+"_model"];
      rig.push(NAMES[p]+": "+t); parts[p]=v; ["model","other"].forEach(function(k){ if(cur[p+"_"+k]) parts[p+"_"+k]=cur[p+"_"+k]; }); });
    rmGo.disabled=true; say("Sending...",true);
    fetch("/reminders/api.php",{method:"POST",headers:{"Content-Type":"application/json"},
      body:JSON.stringify({label:document.getElementById("rm-label").value.trim(),name:name,email:email,repack:dateIn.value,rig:rig.join("; "),parts:parts,website:document.getElementById("rm-web").value})})
      .then(function(r){ return r.json(); })
      .then(function(j){ say(j.msg||"Something went wrong.",j.ok); if(j.ok&&typeof gtag==="function") gtag("event","reminder_signup"); })
      .catch(function(){ say("We couldn't reach the server. Please try again."); })
      .then(function(){ rmGo.disabled=false; });
  });
  rmShow();

  renderRepack(); renderGear();

  // Signed in on this device (the smj flag; the real sign-in is an HttpOnly cookie): show their rigs here,
  // straight from their reminders and their riggers' data cards, and fill in My Rig with the one they pick.
  var meBox=document.getElementById("rig-me"), KM="sm-rig-me";
  if(meBox&&/(?:^|; )smj=1/.test(document.cookie)){
    fetch("/reminders/me.php",{credentials:"same-origin"}).then(function(r){ return r.json(); }).then(function(j){
      if(!j||!j.signed||!j.rigs||!j.rigs.length) return;
      var cur=0; try{ cur=+localStorage.getItem(KM)||0; }catch(e){} if(!j.rigs[cur]) cur=0;
      function use(i){
        var r=j.rigs[i]; cur=i; try{ localStorage.setItem(KM,String(i)); }catch(e){}
        PARTS.forEach(function(p){ sels[p].value=r.sel[p]||""; if(sels[p].value!==(r.sel[p]||"")) sels[p].value=""; extras(p,r.sel); });
        dateIn.value=r.repack||""; update(); rmShow(); draw();
      }
      function draw(){
        var h='<h3>Signed in'+(j.name?" as "+esc(j.name):"")+': your rigs</h3><ul>';
        j.rigs.forEach(function(r,i){
          var left="";
          if(r.due){ var d=parseDay(r.due), t=new Date(); t.setHours(0,0,0,0); var n=Math.round((d-t)/864e5); left=n<0?"Overdue by "+(-n)+" days":n+" days left"; }
          h+='<li'+(i===cur?' class="on"':'')+'><b>'+esc(r.label)+'</b>'+(left?' <span class="me-due'+(r.due&&left.indexOf("Overdue")===0?' over':'')+'">'+esc(left)+'</span>':'')
            +(r.keeper?'<br><span class="me-k">Data card kept by '+esc(r.keeper)+'</span>':'')
            +(r.gear?'<br><span class="me-g">'+esc(r.gear)+'</span>':'')
            +(i===cur?'<br><span class="me-k">Shown below</span>':'<br><button type="button" class="rbtn me-use" data-i="'+i+'">Show this rig below</button>')+'</li>';
        });
        meBox.innerHTML=h+'</ul><p class="rig-note"><a href="/myrig/">Open My Rig</a> &middot; <a href="/signout/">Log out</a></p>';
        meBox.classList.add("show");
        var ro=document.querySelector(".rig-open"); if(ro) ro.classList.add("hide");
      }
      meBox.addEventListener("click",function(e){ var b=e.target.closest(".me-use"); if(b) use(+b.getAttribute("data-i")); });
      use(cur);
    }).catch(function(){});
  }
  // links like /#myrig or /#cat-aads: the sections were hidden until now, so jump once they show
  var target=location.hash&&document.getElementById(location.hash.slice(1));
  if(target&&/^#(myrig|rigpick|cat-)/.test(location.hash)){
    if(target.classList.contains("box")) target.classList.add("expanded");
    setTimeout(function(){ target.scrollIntoView(); },0);
  }
})();
