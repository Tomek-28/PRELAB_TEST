 
<section aria-labelledby="partsTitle">
  <h2 id="partsTitle">Komponenty</h2>
   
  <div style="padding:0 0 10px 0;">
    <div style="position:relative; display:flex; align-items:center;">
      <input type="text" id="componentSearch" placeholder="Hledat komponentu..." style="
        width:100%;
        padding:8px 28px 8px 34px;
        border:1px solid #e2e8f0;
        border-radius:8px;
        font-size:13px;
        font-family:inherit;
        background:#fff;
        color:#1e293b;
        outline:none;
        transition:border-color 0.2s;
        background-image:url('data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2216%22 height=%2216%22 viewBox=%220 0 24 24%22 fill=%22none%22 stroke=%22%231e293b%22 stroke-width=%222%22 stroke-linecap=%22round%22 stroke-linejoin=%22round%22><circle cx=%2211%22 cy=%2211%22 r=%228%22/><line x1=%2221%22 y1=%2221%22 x2=%2216.65%22 y2=%2216.65%22/></svg>');
        background-repeat:no-repeat;
        background-position:10px center;
        background-size:14px;
      " onfocus="this.style.borderColor='#6366f1'" onblur="this.style.borderColor='#e2e8f0'"
         oninput="var c=document.getElementById('componentSearchClear');if(c)c.style.display=this.value?'flex':'none';">
      <button id="componentSearchClear"
        title="Vymazat hledání"
        onclick="var i=document.getElementById('componentSearch');i.value='';i.dispatchEvent(new Event('input'));this.style.display='none';"
        style="display:none;position:absolute;right:7px;top:0;bottom:0;margin:auto;height:18px;width:18px;background:none;border:none;cursor:pointer;padding:0;color:#94a3b8;align-items:center;justify-content:center;border-radius:4px;"
        onmouseover="this.style.color='#475569'" onmouseout="this.style.color='#94a3b8'">
        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
  </div>
   
  <div id="dynamicCategoriesContainer"></div>
</section>
