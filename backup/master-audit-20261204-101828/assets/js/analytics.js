(() => {
  const palette = () => document.documentElement.dataset.theme === 'dark'
    ? ['#60A5FA','#A78BFA','#4ADE80','#FBBF24','#F87171','#2DD4BF','#C084FC','#CBD5E1']
    : ['#163B68','#2563EB','#16A34A','#D97706','#DC2626','#0891B2','#7C3AED','#64748B'];
  const updateChartTheme = chart => {
    const dark = document.documentElement.dataset.theme === 'dark';
    const text = dark ? '#B3C0D1' : '#475569';
    const grid = dark ? '#304158' : '#E2E8F0';
    const chartColors = palette();
    chart.options.color = text;
    if (chart.options.plugins && chart.options.plugins.legend) chart.options.plugins.legend.labels = Object.assign({}, chart.options.plugins.legend.labels, { color: text });
    if (chart.options.plugins && chart.options.plugins.tooltip) chart.options.plugins.tooltip = Object.assign({}, chart.options.plugins.tooltip, {
      backgroundColor: dark ? '#22334B' : '#FFFFFF', titleColor: dark ? '#F1F5F9' : '#172033',
      bodyColor: dark ? '#E2EAF5' : '#334155', borderColor: grid, borderWidth: 1
    });
    Object.values(chart.options.scales || {}).forEach(scale => {
      scale.ticks = Object.assign({}, scale.ticks, { color: text });
      scale.grid = Object.assign({}, scale.grid, { color: grid });
      if (scale.title) scale.title = Object.assign({}, scale.title, { color: text });
    });
    const multiDatasetChart = chart.data.datasets.length > 1;
    chart.data.datasets.forEach((dataset, index) => {
      if (chart.config.type === 'doughnut' || chart.config.type === 'pie') {
        dataset.backgroundColor = chartColors;
        dataset.borderColor = dark ? '#172337' : '#FFFFFF';
      } else if (chart.config.type === 'line') {
        dataset.borderColor = chartColors[index % chartColors.length];
        dataset.pointBackgroundColor = chartColors[index % chartColors.length];
        if (dataset.fill) dataset.backgroundColor = dark ? 'rgba(96,165,250,.2)' : 'rgba(37,99,235,.16)';
      } else {
        const seriesColor = chartColors[index % chartColors.length];
        dataset.backgroundColor = multiDatasetChart ? seriesColor : chartColors;
        dataset.borderColor = multiDatasetChart ? seriesColor : chartColors;
      }
    });
    chart.update('none');
  };
  const titles = { reports:'Reports', report_status:'Reports', report_activity:'Reports', claim_status:'Claims', claim_activity:'Claims', notifications:'Notifications', inventory:'Items', received_activity:'Items', category:'Items', verification:'Verifications', item_verification:'Verifications', handover_activity:'Handovers', users:'Users', system_activity:'Events' };
  const labelText = value => ({LOST:'Lost',FOUND:'Found',OPEN:'Open',MATCHED:'Matched',CLOSED:'Closed',CANCELLED:'Cancelled',ARCHIVED:'Archived',PENDING:'Submitted',UNDER_REVIEW:'Under Review',MORE_INFO:'Additional Evidence Required',APPROVED:'Approved',REJECTED:'Rejected',READY_FOR_RELEASE:'Ready for Handover',COMPLETED:'Completed',RELEASED:'Released',VERIFIED:'Verified',FAILED:'Failed',IN_CUSTODY:'In Custody',office_a:'Office A',staff:'Office B',admin:'Admin',student:'Students'})[value]||value.replaceAll('_',' ').replace(/\b\w/g,char=>char.toUpperCase());
  document.querySelectorAll('[data-analytics-panel]').forEach(panel => {
    const instances = new Map(), exported = new Map();
    const range = panel.querySelector('[data-analytics-range]');
    const custom = panel.querySelector('[data-custom-dates]');
    const update = async () => {
      const params = new URLSearchParams({range:range.value});
      if (range.value === 'custom') { params.set('from',panel.querySelector('[data-date-from]').value); params.set('to',panel.querySelector('[data-date-to]').value); }
      panel.querySelectorAll('[data-chart-card]').forEach(card => { card.classList.add('is-loading'); card.classList.remove('is-empty','is-error'); card.querySelector('[data-chart-state]').hidden=false; card.querySelector('[data-chart-state]').textContent='Loading…'; });
      try {
        if (!window.Chart) throw new Error('Chart library unavailable');
        const res=await fetch(`${panel.dataset.endpoint}?${params}`,{credentials:'same-origin',headers:{Accept:'application/json'}});
        const body=await res.json(); if(!res.ok||!body.ok) throw new Error(body.error||'Unable to load analytics.');
        const period=panel.querySelector('[data-analytics-period]'); period.textContent=`Showing ${body.period.from} through ${body.period.to}`;
        panel.querySelectorAll('[data-chart-card]').forEach(card=>{
          const key=card.dataset.chartCard, data=body.charts[key]||{labels:[],values:[]}, state=card.querySelector('[data-chart-state]'), canvas=card.querySelector('canvas');
          exported.set(key,{labels:data.labels.map(labelText), datasets:data.approved?['submitted','approved','rejected'].map(name=>({name,values:data[name]})):[{name:titles[key]||'Count',values:data.values}],period:body.period});
          if(instances.has(key)){instances.get(key).destroy();instances.delete(key)}
          card.classList.remove('is-loading');
          const hasAnyValue=Array.isArray(data.values)?data.values.some(v=>Number(v)>0):['submitted','approved','rejected'].some(name=>Array.isArray(data[name])&&data[name].some(v=>Number(v)>0));
          if(!data.labels.length||!hasAnyValue){card.classList.add('is-empty');state.textContent='No data available for the selected period.';return}
          const type=({reports:panel.dataset.role==='student'?'doughnut':'bar',report_status:'doughnut',claim_status:'doughnut',claim_activity:'bar',notifications:'doughnut',inventory:'doughnut',category:'doughnut',verification:'doughnut',item_verification:'doughnut',report_activity:'line',received_activity:'line',handover_activity:'bar',users:'doughnut',system_activity:'line'})[key]||'bar';
          const seriesKeys=['submitted','approved','rejected'];
          const hasSeries=seriesKeys.some(name => Array.isArray(data[name]) && data[name].length > 0);
          const chartPalette=palette();
          const datasets = hasSeries
            ? seriesKeys.filter(name => Array.isArray(data[name]) && data[name].length > 0).map((name, i) => ({
                label: name[0].toUpperCase() + name.slice(1),
                data: data[name],
                backgroundColor: chartPalette[i % chartPalette.length],
                borderColor: chartPalette[i % chartPalette.length],
                borderWidth: 2,
                tension: .25,
                fill: false
              }))
            : [{ label: titles[key] || 'Count', data: data.values || [], backgroundColor: type === 'line' ? (document.documentElement.dataset.theme === 'dark' ? 'rgba(96,165,250,.2)' : 'rgba(37,99,235,.16)') : chartPalette, borderColor: type === 'line' ? chartPalette[1] : chartPalette, borderWidth: 2, fill: type === 'line', tension: .25 }];
          state.hidden=true; instances.set(key,new Chart(canvas,{type,data:{labels:data.labels.map(labelText),datasets},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:type==='doughnut'||type==='pie'||hasSeries,position:'bottom'},tooltip:{enabled:true}},scales:['bar','line'].includes(type)?{y:{beginAtZero:true,ticks:{precision:key==='claim_processing_time'?undefined:0},title:{display:key==='claim_processing_time',text:'Average hours'}}}:{},interaction:{mode:'nearest',intersect:true}}}));
          updateChartTheme(instances.get(key));
        });
      } catch(err) { panel.querySelectorAll('[data-chart-card]').forEach(card=>{card.classList.remove('is-loading');card.classList.add('is-error');card.querySelector('[data-chart-state]').textContent='Unable to load this chart. Use Refresh to try again.';}); }
    };
    document.addEventListener('smartcampus:themechange',()=>instances.forEach(updateChartTheme));
    range.addEventListener('change',()=>{custom.hidden=range.value!=='custom';if(range.value!=='custom')update()});
    panel.querySelector('[data-analytics-refresh]').addEventListener('click',update);
    panel.querySelectorAll('[data-chart-export]').forEach(button=>button.addEventListener('click',()=>{
      const record=exported.get(button.dataset.chartExport); if(!record)return;
      const csvCell=value=>'"'+String(value??'').replaceAll('"','""')+'"';
      const rows=[['Period',record.period.from,record.period.to],['Label',...record.datasets.map(dataset=>dataset.name)]];
      record.labels.forEach((label,index)=>rows.push([label,...record.datasets.map(dataset=>dataset.values[index]??0)]));
      const blob=new Blob([rows.map(row=>row.map(csvCell).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'}),url=URL.createObjectURL(blob),link=document.createElement('a');
      link.href=url;link.download=`smart-campus-${button.dataset.chartExport}-${record.period.from}-${record.period.to}.csv`;link.click();URL.revokeObjectURL(url);
    }));
    panel.querySelectorAll('[data-date-from],[data-date-to]').forEach(input=>input.addEventListener('change',()=>{if(panel.querySelector('[data-date-from]').value&&panel.querySelector('[data-date-to]').value)update()}));
    update();
  });
})();
