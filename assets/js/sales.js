/* POS, FEFO allocation, immutable sales history and receipts share centralized inventory state. */
window.PharmaCareSales=(()=>{
let cart=[],search='',category='all',payment='Cash',customerId='',prescriptionId='',amount='',isSaleProcessing=false;
const pageSize=10;
const salesList={query:'',payment:'all',status:'all',date:'all',from:'',to:'',page:1};
const receiptList={query:'',payment:'all',date:'all',from:'',to:'',page:1};
const esc=v=>String(v??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c])),
money=v=>`UGX ${Number(v||0).toLocaleString('en-US')}`,
dateOnly=v=>new Intl.DateTimeFormat('en-UG',{day:'2-digit',month:'short',year:'numeric'}).format(new Date(v)),
timeOnly=v=>new Intl.DateTimeFormat('en-UG',{hour:'numeric',minute:'2-digit'}).format(new Date(v)).toUpperCase(),
date=v=>`${dateOnly(v)} ${timeOnly(v)}`,
med=(s,id)=>s.mockMedicines.find(x=>x.id===Number(id)),
sale=(s,id)=>s.mockSales.find(x=>x.id===Number(id)),
visibleSales=s=>s.mockSales.filter(row=>Number(row.branchId)===Number(s.activeBranchId)&&canViewSale(s,row)),
stock=(s,id)=>s.getMedicineSaleableStock(id);

const saleTime=row=>row.soldAt||row.saleDate,
dateKey=value=>{const parsed=new Date(value);return `${parsed.getFullYear()}-${String(parsed.getMonth()+1).padStart(2,'0')}-${String(parsed.getDate()).padStart(2,'0')}`;},
customerName=(s,row)=>row?.customerId==null?'Walk-in Customer':s.mockCustomers.find(customer=>customer.id===row.customerId)?.name||'Unavailable Customer',
sellerName=(s,row)=>s.mockUsers.find(user=>user.id===row.userId)?.name||'Unavailable User',
saleReference=row=>row.reference||row.saleReference||`Sale #${row.id}`,
receiptReference=row=>row.reference||row.receiptNumber||`Receipt #${row.id}`,
saleItemCount=(s,saleId)=>s.mockSaleItems.filter(item=>item.saleId===saleId).length,
rangeInvalid=filters=>Boolean(filters.from&&filters.to&&filters.from>filters.to),
dateTime=value=>`${dateOnly(value)}<span class="sales-list-time">${timeOnly(value)}</span>`;

function matchesDate(value,filters,now){
 if(rangeInvalid(filters))return false;
 const timestamp=new Date(value),today=dateKey(now);
 if(filters.date==='today')return dateKey(value)===today;
 if(filters.date==='7'){const start=new Date(now);start.setDate(start.getDate()-6);start.setHours(0,0,0,0);return timestamp>=start;}
 if(filters.date==='30'){const start=new Date(now);start.setDate(start.getDate()-29);start.setHours(0,0,0,0);return timestamp>=start;}
 if(filters.date==='custom'){
  const from=filters.from?new Date(`${filters.from}T00:00:00`):null,to=filters.to?new Date(`${filters.to}T23:59:59.999`):null;
  return(!from||timestamp>=from)&&(!to||timestamp<=to);
 }
 return true;
}
function canViewSale(s,row){
 const user=s.currentUser,role=s.currentRole||user?.roleCode;
 if(!user||!row)return false;
 if(!s.isRecordInActiveBranch(row))return false;
 if(user.roleCode&&role!==user.roleCode)return false;
 if(role==='ADMIN'||role==='PHARMACIST')return true;
 return role==='CASHIER'&&String(row.userId)===String(user.id);
}
function canViewReceipt(s,receiptRow){
 if(!receiptRow)return false;
 const linkedSale=s.mockSales.find(row=>String(row.id)===String(receiptRow.saleId));
 return Boolean(linkedSale&&linkedSale.status==='Completed'&&(s.currentRole==='ADMIN'||canViewSale(s,linkedSale)));
}
function resolveSaleAccess(s,id){
 const row=s.mockSales.find(item=>String(item.id)===String(id));
 if(!row)return{status:'not-found'};
 return canViewSale(s,row)?{status:'allowed',sale:row}:{status:'denied'};
}
function resolveReceiptAccess(s,id){
 const receiptRow=s.mockReceipts.find(item=>String(item.id)===String(id));
 if(!receiptRow)return{status:'not-found'};
 const linkedSale=s.mockSales.find(row=>String(row.id)===String(receiptRow.saleId));
 if(!linkedSale||linkedSale.status!=='Completed')return{status:'not-found'};
 return canViewReceipt(s,receiptRow)?{status:'allowed',receipt:receiptRow,sale:linkedSale}:{status:'denied'};
}
function recordBoundary(kind,status){
 const isSale=kind==='sale',denied=status==='denied';
 const heading=denied?'Access Denied':`${isSale?'Sale':'Receipt'} not found.`;
 const explanation=denied?`You do not have permission to view this ${kind}.`:`The requested ${kind}${isSale?'':' or its linked sale'} could not be found.`;
 const destination=isSale?'history':'receipts',backLabel=isSale?'Back to Sales History':'Back to Receipts';
 return `<section class="sales-page sales-record-boundary" aria-labelledby="recordBoundaryTitle"><article class="app-card"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="${denied?'shield-alert':'file-question'}" aria-hidden="true"></i></span><h1 id="recordBoundaryTitle">${heading}</h1><p>${explanation}</p><button class="btn btn-secondary mt-3" type="button" data-sales-nav="${destination}"><i data-lucide="arrow-left" aria-hidden="true"></i>${backLabel}</button></div></article></section>`;
}

function paymentSummary(s){
 const total=cart.reduce((sum,line)=>sum+(med(s,line.medicineId)?.sellingPrice||0)*line.quantity,0);
 const mobile=payment==='Mobile Money',paid=mobile?total:Number(amount)||0,insufficientCash=cart.length>0&&!mobile&&paid<total;
 return{total,paid,change:mobile?0:Math.max(0,paid-total),insufficientCash,canComplete:!isSaleProcessing&&cart.length>0&&!insufficientCash};
}
function setPosError(root,message=''){const feedback=root?.querySelector('#posError');if(!feedback)return;feedback.textContent=message;feedback.classList.toggle('d-block',Boolean(message));}
function updatePaymentSummary(s,root,message=''){
 const summary=paymentSummary(s);if(!root)return summary;
 root.querySelector('.pos-change strong')?.replaceChildren(document.createTextNode(money(summary.change)));
 setPosError(root,message||(summary.insufficientCash?'Insufficient amount paid.':''));
 const complete=root.querySelector('#completeSale');if(complete){complete.disabled=!summary.canComplete;complete.classList.toggle('is-loading',isSaleProcessing);}
 return summary;
}
function allocation(s,id,quantity){
 if(med(s,id)?.status!=='Active')return null;
 let remaining=quantity;
 const rows=s.mockBatches.filter(b=>Number(b.branchId)===Number(s.activeBranchId)&&b.medicineId===Number(id)&&b.quantityRemaining>0&&s.getBatchExpiryStatus(b)!=='Expired')
 .sort((a,b)=>new Date(a.expiryDate)-new Date(b.expiryDate)||new Date(a.receivedDate)-new Date(b.receivedDate)||a.id-b.id)
 .map(batch=>{const allocated=Math.min(remaining,batch.quantityRemaining);remaining-=allocated;return{batch,quantity:allocated};}).filter(row=>row.quantity);
 return remaining?null:rows;
}
function pos(s){
 const activePrescription=prescriptionId?s.mockPrescriptions.find(row=>String(row.id)===String(prescriptionId)):null;
 if(activePrescription)return prescriptionPos(s,activePrescription);
 const catalog=s.mockMedicines.filter(m=>m.status==='Active'&&(category==='all'||m.categoryId===Number(category))&&(`${m.name} ${m.genericName} ${m.strength}`.toLowerCase().includes(search.toLowerCase()))),
 summary=paymentSummary(s),mobile=payment==='Mobile Money';
 return `<section class="sales-page"><header class="sales-header"><div><div class="medicine-breadcrumbs">Sales <i data-lucide="chevron-right"></i> Point of Sale</div><h1>Point of Sale</h1><p>Create and complete pharmacy sales.</p></div></header><div class="pos-layout"><div><section class="pos-filter"><div class="input-icon"><i data-lucide="search"></i><input id="posSearch" class="form-control" value="${esc(search)}" placeholder="Search medicines..."></div><select id="posCategory" class="form-select"><option value="all">All Categories</option>${s.mockCategories.filter(c=>c.status==='Active').map(c=>`<option value="${c.id}"${category==c.id?' selected':''}>${esc(c.name)}</option>`).join('')}</select></section><div class="pos-catalog">${catalog.map(m=>`<button class="pos-medicine" data-add="${m.id}"${stock(s,m.id)<1?' disabled':''}><strong>${esc(m.name)}</strong><span>${esc(m.genericName)} &middot; ${esc(m.strength)} ${esc(m.dosageForm)}</span><b>${money(m.sellingPrice)}</b><small>${stock(s,m.id)} saleable units</small></button>`).join('')||'<p class="text-secondary">No saleable medicines match this search.</p>'}</div></div><aside class="app-card pos-cart"><h2>Current Sale</h2><label class="form-label" for="posCustomer">Customer</label><select id="posCustomer" class="form-select"><option value="">Walk-in Customer</option>${s.mockCustomers.filter(c=>c.status==='Active').map(c=>`<option value="${c.id}"${customerId==c.id?' selected':''}>${esc(c.name)}</option>`).join('')}</select><div class="cart-lines">${cart.length?cart.map(line=>{const m=med(s,line.medicineId);return `<div class="cart-line"><div><strong>${esc(m.name)}</strong><span>${money(m.sellingPrice)} each</span></div><div class="qty"><button data-qty="${m.id}" data-delta="-1">-</button><input data-quantity="${m.id}" type="number" min="1" value="${line.quantity}"><button data-qty="${m.id}" data-delta="1">+</button></div><strong>${money(line.quantity*m.sellingPrice)}</strong><button class="remove-line" data-remove="${m.id}"><i data-lucide="x"></i></button></div>`;}).join(''):'<div class="empty-state"><p>Your cart is empty.<br>Search for medicines and add them to begin a sale.</p></div>'}</div><div class="pos-total"><span>Total</span><strong>${money(summary.total)}</strong></div><label class="form-label" for="posPayment">Payment Method *</label><select id="posPayment" class="form-select"><option>Cash</option><option${mobile?' selected':''}>Mobile Money</option></select><label class="form-label mt-2" for="posAmount">Amount Paid</label><input id="posAmount" class="form-control" type="number" min="0" value="${mobile?summary.total:esc(amount)}"${mobile?' readonly':''}><p class="pos-change">Change: <strong>${money(summary.change)}</strong></p><div class="invalid-feedback d-none" id="posError"></div><div class="d-grid gap-2"><button class="btn btn-primary" id="completeSale"${summary.canComplete?'':' disabled'}><i data-lucide="check-circle"></i>Complete Sale</button><button class="btn btn-secondary" id="clearSale"${cart.length&&!isSaleProcessing?'':' disabled'}>Clear Cart</button></div></aside></div></section>`;
}
function prescriptionPos(s,prescription){
 const summary=paymentSummary(s),mobile=payment==='Mobile Money',customer=s.mockCustomers.find(row=>String(row.id)===String(prescription.customerId));
 const lines=cart.map(line=>{const medicine=med(s,line.medicineId);return `<div class="cart-line prescription-cart-line"><div><strong>${esc(medicine?.name||'Unavailable Medicine')}</strong><span>${money(medicine?.sellingPrice)} each</span></div><span class="prescription-quantity">Qty ${line.quantity}</span><strong>${money(line.quantity*(medicine?.sellingPrice||0))}</strong></div>`;}).join('')||'<div class="empty-state"><p>No prescription items are available for dispensing.</p></div>';
 return `<section class="sales-page"><header class="sales-header"><div><div class="medicine-breadcrumbs">Pharmacy <i data-lucide="chevron-right"></i> Prescriptions <i data-lucide="chevron-right"></i> Dispense</div><h1>Prescription Dispensing</h1><p>Complete this prescribed sale using the existing payment and FEFO checkout.</p></div></header><div class="pos-layout"><div><article class="app-card prescription-pos-context"><span><i data-lucide="file-text" aria-hidden="true"></i></span><div><strong>Dispensing ${esc(prescription.prescriptionReference)}</strong><p>Prescribed medicines, quantities, and customer are locked. Completing this sale updates the prescription only after the existing POS transaction succeeds.</p></div></article></div><aside class="app-card pos-cart"><h2>Prescription Sale</h2><label class="form-label" for="posCustomer">Customer</label><input id="posCustomer" class="form-control" value="${esc(customer?.name||'Walk-in Customer')}" readonly><p class="pos-prescription-note">Customer selection is fixed to this prescription.</p><div class="cart-lines">${lines}</div><div class="pos-total"><span>Total</span><strong>${money(summary.total)}</strong></div><label class="form-label" for="posPayment">Payment Method *</label><select id="posPayment" class="form-select"><option>Cash</option><option${mobile?' selected':''}>Mobile Money</option></select><label class="form-label mt-2" for="posAmount">Amount Paid</label><input id="posAmount" class="form-control" type="number" min="0" value="${mobile?summary.total:esc(amount)}"${mobile?' readonly':''}><p class="pos-change">Change: <strong>${money(summary.change)}</strong></p><div class="invalid-feedback d-none" id="posError"></div><div class="d-grid gap-2"><button class="btn btn-primary" id="completeSale"${summary.canComplete?'':' disabled'}><i data-lucide="check-circle"></i>Complete Sale</button><button class="btn btn-secondary" id="clearSale"${cart.length&&!isSaleProcessing?'':' disabled'}>Cancel Dispensing</button></div></aside></div></section>`;
}
function filteredSales(s){
 const query=salesList.query.trim().toLowerCase();
 return visibleSales(s).filter(row=>{
  const searchable=[saleReference(row),customerName(s,row),sellerName(s,row)].join(' ').toLowerCase();
  return(!query||searchable.includes(query))
   &&(salesList.payment==='all'||row.paymentMethod===salesList.payment)
   &&(salesList.status==='all'||row.status===salesList.status)
   &&matchesDate(saleTime(row),salesList,s.demoNow);
 }).sort((a,b)=>new Date(saleTime(b))-new Date(saleTime(a)));
}
function authorizedReceipts(s){
 const permittedSales=new Map(visibleSales(s).map(row=>[row.id,row]));
 return s.mockReceipts.map(receiptRow=>({receipt:receiptRow,sale:permittedSales.get(receiptRow.saleId)}))
  .filter(entry=>entry.sale&&entry.sale.status==='Completed');
}
function filteredReceipts(s){
 const query=receiptList.query.trim().toLowerCase();
 return authorizedReceipts(s).filter(({receipt:receiptRow,sale:linkedSale})=>{
  const searchable=[receiptReference(receiptRow),saleReference(linkedSale),customerName(s,linkedSale),sellerName(s,linkedSale)].join(' ').toLowerCase();
  return(!query||searchable.includes(query))
   &&(receiptList.payment==='all'||linkedSale.paymentMethod===receiptList.payment)
   &&matchesDate(receiptRow.issuedAt||saleTime(linkedSale),receiptList,s.demoNow);
 }).sort((a,b)=>new Date(b.receipt.issuedAt||saleTime(b.sale))-new Date(a.receipt.issuedAt||saleTime(a.sale)));
}
function dateControls(prefix,filters){
 const invalid=rangeInvalid(filters);
 return `<div class="filter-control"><label class="form-label" for="${prefix}Date">Date</label><select class="form-select" id="${prefix}Date"><option value="all"${filters.date==='all'?' selected':''}>All Dates</option><option value="today"${filters.date==='today'?' selected':''}>Today</option><option value="7"${filters.date==='7'?' selected':''}>Last 7 Days</option><option value="30"${filters.date==='30'?' selected':''}>Last 30 Days</option><option value="custom"${filters.date==='custom'?' selected':''}>Custom Range</option></select></div><div class="filter-control sales-date-control"><label class="form-label" for="${prefix}From">From Date</label><input class="form-control${invalid?' is-invalid':''}" id="${prefix}From" type="date" value="${filters.from}"></div><div class="filter-control sales-date-control"><label class="form-label" for="${prefix}To">To Date</label><input class="form-control${invalid?' is-invalid':''}" id="${prefix}To" type="date" value="${filters.to}">${invalid?'<div class="invalid-feedback d-block">From Date must not be later than To Date.</div>':''}</div>`;
}
function salesFilters(){
 return `<section class="filter-bar sales-list-filters mb-3" aria-label="Sales history filters"><div class="filter-control search-control"><label class="form-label" for="salesSearch">Search sales</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" id="salesSearch" type="search" value="${esc(salesList.query)}" placeholder="Search sales..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="salesPayment">Payment Method</label><select class="form-select" id="salesPayment"><option value="all">All Payment Methods</option><option value="Cash"${salesList.payment==='Cash'?' selected':''}>Cash</option><option value="Mobile Money"${salesList.payment==='Mobile Money'?' selected':''}>Mobile Money</option></select></div><div class="filter-control"><label class="form-label" for="salesStatus">Status</label><select class="form-select" id="salesStatus"><option value="all">All Statuses</option><option value="Completed"${salesList.status==='Completed'?' selected':''}>Completed</option><option value="Cancelled"${salesList.status==='Cancelled'?' selected':''}>Cancelled</option></select></div>${dateControls('sales',salesList)}<button class="btn btn-outline-primary" type="button" data-sales-list-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button></section>`;
}
function receiptFilters(){
 return `<section class="filter-bar sales-list-filters mb-3" aria-label="Receipt filters"><div class="filter-control search-control"><label class="form-label" for="receiptSearch">Search receipts</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" id="receiptSearch" type="search" value="${esc(receiptList.query)}" placeholder="Search receipts..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="receiptPayment">Payment Method</label><select class="form-select" id="receiptPayment"><option value="all">All Payment Methods</option><option value="Cash"${receiptList.payment==='Cash'?' selected':''}>Cash</option><option value="Mobile Money"${receiptList.payment==='Mobile Money'?' selected':''}>Mobile Money</option></select></div>${dateControls('receipt',receiptList)}<button class="btn btn-outline-primary" type="button" data-receipt-list-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button></section>`;
}
function pager(kind,filters,total,pageCount,noun){
 const start=total?(filters.page-1)*pageSize+1:0,end=Math.min(filters.page*pageSize,total);
 const pages=Array.from({length:pageCount},(_,index)=>index+1).map(number=>`<li class="page-item${number===filters.page?' active':''}"><button class="page-link" type="button" data-${kind}-page="${number}" aria-label="Page ${number}"${number===filters.page?' aria-current="page"':''}>${number}</button></li>`).join('');
 return `<div class="table-footer"><span>Showing ${start}&ndash;${end} of ${total} ${noun}${total===1?'':'s'}</span><nav aria-label="${noun} pagination"><ul class="pagination pagination-sm app-pagination"><li class="page-item${filters.page===1?' disabled':''}"><button class="page-link" type="button" data-${kind}-page="${filters.page-1}"${filters.page===1?' disabled':''}>Previous</button></li>${pages}<li class="page-item${filters.page===pageCount?' disabled':''}"><button class="page-link" type="button" data-${kind}-page="${filters.page+1}"${filters.page===pageCount?' disabled':''}>Next</button></li></ul></nav></div>`;
}
function emptyRow(type,authorizedCount,filters,colspan){
 const hasSearch=Boolean(filters.query.trim()),hasFilters=filters.payment!=='all'||filters.status&&filters.status!=='all'||filters.date!=='all'||filters.from||filters.to;
 const title=!authorizedCount?`No ${type}s have been ${type==='sale'?'recorded':'generated'} yet.`:hasSearch?`No ${type}s match your search.`:`No ${type}s match the selected filters.`;
 const reset=authorizedCount&&hasFilters?`<button class="btn btn-outline-primary mt-3" type="button" data-${type==='sale'?'sales':'receipt'}-list-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>`:'';
 return `<tr><td colspan="${colspan}"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="${type==='sale'?'history':'receipt'}" aria-hidden="true"></i></span><h2>${title}</h2><p>Try adjusting the search or filters to view matching records.</p>${reset}</div></td></tr>`;
}
function history(s){
 const authorized=visibleSales(s),rows=filteredSales(s),pageCount=Math.max(1,Math.ceil(rows.length/pageSize));if(salesList.page>pageCount)salesList.page=pageCount;
 const pageRows=rows.slice((salesList.page-1)*pageSize,salesList.page*pageSize),showSeller=s.currentRole!=='CASHIER',columns=showSeller?9:8;
 return `<section class="sales-page sales-list-page"><header class="sales-header"><div><div class="medicine-breadcrumbs">Sales <i data-lucide="chevron-right" aria-hidden="true"></i> Sales History</div><h1>Sales History</h1><p>Review completed and historical pharmacy sales transactions.</p></div></header>${salesFilters()}<article class="app-card table-card sales-list-table"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Sale Reference</th><th>Date / Time</th><th>Customer</th>${showSeller?'<th>Processed By</th>':''}<th class="numeric">Items</th><th class="numeric">Total</th><th>Payment Method</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>${pageRows.length?pageRows.map(row=>`<tr><td><strong class="sales-reference">${esc(saleReference(row))}</strong></td><td>${dateTime(saleTime(row))}</td><td>${esc(customerName(s,row))}</td>${showSeller?`<td>${esc(sellerName(s,row))}</td>`:''}<td class="numeric">${saleItemCount(s,row.id)}</td><td class="numeric"><strong>${money(row.totalAmount)}</strong></td><td>${esc(row.paymentMethod)}</td><td><span class="badge-status ${row.status==='Completed'?'success':'danger'}">${esc(row.status)}</span></td><td class="table-actions"><button class="btn btn-outline-primary sales-action-button" type="button" data-sale-details="${row.id}" aria-label="View sale ${esc(saleReference(row))}"><i data-lucide="eye" aria-hidden="true"></i><span>View</span></button></td></tr>`).join(''):emptyRow('sale',authorized.length,salesList,columns)}</tbody></table></div>${pager('sales',salesList,rows.length,pageCount,'sale')}</article></section>`;
}
function receipts(s){
 const authorized=authorizedReceipts(s),rows=filteredReceipts(s),pageCount=Math.max(1,Math.ceil(rows.length/pageSize));if(receiptList.page>pageCount)receiptList.page=pageCount;
 const pageRows=rows.slice((receiptList.page-1)*pageSize,receiptList.page*pageSize),showSeller=s.currentRole!=='CASHIER',columns=showSeller?8:7;
 return `<section class="sales-page sales-list-page"><header class="sales-header"><div><div class="medicine-breadcrumbs">Sales <i data-lucide="chevron-right" aria-hidden="true"></i> Receipts</div><h1>Receipts</h1><p>View and print completed pharmacy sale receipts.</p></div></header>${receiptFilters()}<article class="app-card table-card sales-list-table"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Receipt Reference</th><th>Sale Reference</th><th>Date / Time</th><th>Customer</th>${showSeller?'<th>Processed By</th>':''}<th class="numeric">Total</th><th>Payment Method</th><th class="table-actions">Actions</th></tr></thead><tbody>${pageRows.length?pageRows.map(({receipt:receiptRow,sale:linkedSale})=>`<tr><td><strong class="sales-reference">${esc(receiptReference(receiptRow))}</strong></td><td>${esc(saleReference(linkedSale))}</td><td>${dateTime(receiptRow.issuedAt||saleTime(linkedSale))}</td><td>${esc(customerName(s,linkedSale))}</td>${showSeller?`<td>${esc(sellerName(s,linkedSale))}</td>`:''}<td class="numeric"><strong>${money(receiptRow.totalAmount??linkedSale.totalAmount)}</strong></td><td>${esc(linkedSale.paymentMethod)}</td><td class="table-actions"><div class="sales-row-actions"><button class="btn btn-outline-primary sales-action-button" type="button" data-receipt-view="${receiptRow.id}" aria-label="View receipt ${esc(receiptReference(receiptRow))}"><i data-lucide="eye" aria-hidden="true"></i><span>View Receipt</span></button><button class="btn btn-outline-primary sales-action-button" type="button" data-receipt-print="${receiptRow.id}" aria-label="Print receipt ${esc(receiptReference(receiptRow))}"><i data-lucide="printer" aria-hidden="true"></i><span>Print Receipt</span></button></div></td></tr>`).join(''):emptyRow('receipt',authorized.length,receiptList,columns)}</tbody></table></div>${pager('receipt',receiptList,rows.length,pageCount,'receipt')}</article></section>`;
}
function saleItemAllocations(s,itemId){
 return s.mockSaleItemBatches.filter(link=>String(link.saleItemId)===String(itemId)).map(link=>({link,batch:s.mockBatches.find(batch=>String(batch.id)===String(link.medicineBatchId))}));
}
function allocationIntegrity(s,item,saleRow=null){
 const allocations=saleItemAllocations(s,item.id),sum=allocations.reduce((total,entry)=>total+Number(entry.link.quantity||0),0);
 const hasCrossBranchBatch=Boolean(saleRow&&allocations.some(entry=>entry.batch&&Number(entry.batch.branchId)!==Number(saleRow.branchId)));
 return{allocations,sum,matches:allocations.length>0&&sum===Number(item.quantity)&&!hasCrossBranchBatch,hasMissingBatch:allocations.some(entry=>!entry.batch),hasCrossBranchBatch};
}
function allocationCell(s,row,item){
 const integrity=allocationIntegrity(s,item,row);
 if(!integrity.allocations.length)return `<div class="allocation-unavailable"><i data-lucide="circle-alert" aria-hidden="true"></i><span>Batch allocation unavailable for this historical record.</span></div>`;
 const warning=!integrity.matches||integrity.hasMissingBatch?'<span class="allocation-warning">Allocation mismatch detected.</span>':'';
 return `<div class="sale-allocation-summary"><strong>${integrity.allocations.length} ${integrity.allocations.length===1?'Batch':'Batches'}</strong><button class="btn btn-outline-primary btn-sm" type="button" data-allocation-item="${item.id}" data-allocation-sale="${row.id}" aria-label="View batch allocation for ${esc(med(s,item.medicineId)?.name||'sale item')}"><i data-lucide="boxes" aria-hidden="true"></i>View Allocation</button>${warning}</div>`;
}
function saleDetails(s,id){
 const access=resolveSaleAccess(s,id);
 if(access.status!=='allowed')return recordBoundary('sale',access.status);
 const row=access.sale,items=s.mockSaleItems.filter(item=>String(item.saleId)===String(row.id)),seller=s.mockUsers.find(item=>item.id===row.userId);
 const receiptRow=s.mockReceipts.find(item=>String(item.saleId)===String(row.id)),validReceipt=Boolean(receiptRow&&row.status==='Completed');
 const subtotal=Number(row.subtotal??row.totalAmount),total=Number(row.totalAmount),paid=Number(row.amountPaid??row.totalAmount),change=Number(row.changeAmount??0);
 const itemTotal=items.reduce((sum,item)=>sum+Number(item.lineTotal??(item.quantity*item.unitPrice)),0),reconciled=itemTotal===subtotal;
 const branchName=s.getBranchById(row.branchId)?.name||'Unavailable Branch';
 const actions=`<div class="sale-detail-actions"><span class="badge-status neutral">Branch: ${esc(branchName)}</span><button class="btn btn-secondary" type="button" data-sales-nav="history"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Sales History</button>${validReceipt?`<button class="btn btn-outline-primary" type="button" data-sale-receipt="${receiptRow.id}"><i data-lucide="receipt" aria-hidden="true"></i>View Receipt</button><button class="btn btn-primary" type="button" data-sale-receipt-print="${receiptRow.id}"><i data-lucide="printer" aria-hidden="true"></i>Print Receipt</button>`:''}</div>`;
 const receiptInfo=validReceipt?`<article class="app-card sale-receipt-card"><div><span class="sale-detail-icon"><i data-lucide="receipt" aria-hidden="true"></i></span><div><h2>Receipt Information</h2><p>Receipt ${esc(receiptReference(receiptRow))} &middot; issued ${date(receiptRow.issuedAt||saleTime(row))}</p></div></div><strong>${money(receiptRow.totalAmount??total)}</strong></article>`:row.status==='Completed'?`<div class="alert alert-warning sale-integrity-alert" role="status"><i data-lucide="triangle-alert" aria-hidden="true"></i><div><strong>Receipt record unavailable.</strong><span>This completed sale has no linked receipt. No receipt was generated from this page.</span></div></div>`:`<article class="app-card sale-receipt-card"><div><span class="sale-detail-icon muted"><i data-lucide="receipt" aria-hidden="true"></i></span><div><h2>Receipt Information</h2><p>No receipt is available for this cancelled sale.</p></div></div></article>`;
 return `<section class="sales-page sale-details-page"><header class="sales-header sales-detail-header"><div><div class="medicine-breadcrumbs">Sales <i data-lucide="chevron-right" aria-hidden="true"></i> Sales History <i data-lucide="chevron-right" aria-hidden="true"></i> ${esc(saleReference(row))}</div><div class="sale-title-line"><h1>Sale Details</h1><span class="badge-status ${row.status==='Completed'?'success':'danger'}">${esc(row.status)}</span></div><p>Review transaction, payment and inventory allocation details.</p><strong class="sale-detail-reference">${esc(saleReference(row))}</strong></div>${actions}</header><div class="sale-detail-grid"><article class="app-card sale-detail-card"><div class="sale-card-heading"><span class="sale-detail-icon"><i data-lucide="receipt-text" aria-hidden="true"></i></span><h2>Transaction Information</h2></div><dl class="sale-detail-list"><div><dt>Sale Reference</dt><dd>${esc(saleReference(row))}</dd></div><div><dt>Status</dt><dd><span class="badge-status ${row.status==='Completed'?'success':'danger'}">${esc(row.status)}</span></dd></div><div><dt>Date / Time</dt><dd>${date(saleTime(row))}</dd></div><div><dt>Customer</dt><dd>${esc(customerName(s,row))}</dd></div><div><dt>Processed By</dt><dd>${esc(seller?.name||'Unavailable User')}<span>${esc(seller?.role||'')}</span></dd></div></dl></article><article class="app-card sale-detail-card"><div class="sale-card-heading"><span class="sale-detail-icon"><i data-lucide="wallet-cards" aria-hidden="true"></i></span><h2>Payment Information</h2></div><dl class="sale-detail-list payment"><div><dt>Payment Method</dt><dd>${esc(row.paymentMethod)}</dd></div><div><dt>Subtotal</dt><dd>${money(subtotal)}</dd></div><div><dt>Total</dt><dd><strong>${money(total)}</strong></dd></div><div><dt>Amount Paid</dt><dd>${money(paid)}</dd></div><div><dt>Change</dt><dd>${money(change)}</dd></div></dl></article></div>${!reconciled?`<div class="alert alert-warning sale-integrity-alert" role="status"><i data-lucide="triangle-alert" aria-hidden="true"></i><div><strong>Sale total mismatch detected.</strong><span>Sale Item totals equal ${money(itemTotal)}, but the committed subtotal is ${money(subtotal)}.</span></div></div>`:''}<article class="app-card table-card sale-items-card"><div class="sale-section-heading"><div><h2>Sale Items</h2><p>Historical medicine prices and committed physical batch allocations.</p></div><span>${items.length} ${items.length===1?'item':'items'}</span></div><div class="table-responsive"><table class="table app-table sale-items-table"><thead><tr><th>Medicine</th><th class="numeric">Quantity</th><th class="numeric">Unit Price</th><th class="numeric">Line Total</th><th>Batch Allocation</th></tr></thead><tbody>${items.length?items.map(item=>{const medicine=med(s,item.medicineId),lineTotal=Number(item.lineTotal??(item.quantity*item.unitPrice)),lineMatches=lineTotal===Number(item.quantity)*Number(item.unitPrice);return `<tr><td><strong>${esc(medicine?.name||'Unavailable Medicine')}</strong><span class="medicine-secondary">${esc(medicine?`${medicine.strength} · ${medicine.dosageForm}`:'')}</span></td><td class="numeric">${item.quantity}</td><td class="numeric">${money(item.unitPrice)}</td><td class="numeric"><strong>${money(lineTotal)}</strong>${lineMatches?'':'<span class="allocation-warning">Line total mismatch.</span>'}</td><td>${allocationCell(s,row,item)}</td></tr>`;}).join(''):`<tr><td colspan="5"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="package-open" aria-hidden="true"></i></span><h2>No Sale Items found.</h2><p>This transaction has no committed Sale Item records.</p></div></td></tr>`}</tbody></table></div><div class="sale-items-totals"><span>Subtotal <strong>${money(subtotal)}</strong></span><span>Total <strong>${money(total)}</strong></span></div></article>${receiptInfo}</section>`;
}
function openAllocationModal(s,saleId,itemId){
 const access=resolveSaleAccess(s,saleId);
 if(access.status!=='allowed'){window.PharmaCareApp.navigateSales('details',saleId);return;}
 const item=s.mockSaleItems.find(row=>String(row.id)===String(itemId)&&String(row.saleId)===String(access.sale.id));
 if(!item){window.PharmaCareComponents.showToast('error','The selected Sale Item is unavailable.');return;}
 const medicine=med(s,item.medicineId),integrity=allocationIntegrity(s,item,access.sale),modal=document.getElementById('appModal');
 document.getElementById('appModalTitle').textContent='Batch Allocation';
 const warning=!integrity.allocations.length
  ? `<div class="allocation-empty"><i data-lucide="circle-alert" aria-hidden="true"></i><div><strong>Batch allocation unavailable for this historical record.</strong><span>No allocation has been inferred or created.</span></div></div>`
  : !integrity.matches||integrity.hasMissingBatch
   ? `<div class="alert alert-warning sale-integrity-alert" role="status"><i data-lucide="triangle-alert" aria-hidden="true"></i><div><strong>Allocation mismatch detected.</strong><span>Sale Item quantity is ${item.quantity}, while committed allocations total ${integrity.sum}.</span></div></div>`
   : '';
 const rows=integrity.allocations.map(({link,batch})=>`<article class="allocation-record"><div><span>Batch Number</span><strong>${esc(batch?.batchNumber||'Unavailable Batch')}</strong></div><div><span>Allocated Quantity</span><strong>${link.quantity} ${esc(medicine?.unit||'units')}</strong></div><div><span>Expiry Date</span><strong>${batch?dateOnly(batch.expiryDate):'Unavailable'}</strong></div>${batch?`<button class="btn btn-outline-primary btn-sm" type="button" data-allocation-batch="${batch.id}" aria-label="View batch ${esc(batch.batchNumber)}"><i data-lucide="eye" aria-hidden="true"></i>View Batch</button>`:''}</article>`).join('');
 document.getElementById('appModalBody').innerHTML=`<div class="allocation-modal-intro"><strong>${esc(medicine?.name||'Unavailable Medicine')}</strong><span>${esc(medicine?`${medicine.strength} · ${medicine.dosageForm}`:'')} · Sale Item quantity: ${item.quantity}</span></div>${warning}<div class="allocation-records">${rows}</div>`;
 document.getElementById('appModalFooter').innerHTML='<button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button>';
 modal.querySelectorAll('[data-allocation-batch]').forEach(button=>button.addEventListener('click',()=>{
  window.bootstrap.Modal.getOrCreateInstance(modal).hide();
  window.setTimeout(()=>window.PharmaCareBatchDetails?.open(s,button.dataset.allocationBatch),180);
 }));
 window.bootstrap.Modal.getOrCreateInstance(modal).show();
 window.PharmaCareComponents.refreshIcons(modal);
}
function receipt(s,id){
 const access=resolveReceiptAccess(s,id);
 if(access.status!=='allowed')return recordBoundary('receipt',access.status);
 const receiptRow=access.receipt,row=access.sale;
 const lines=s.mockSaleItems.filter(i=>i.saleId===row.id);
 const branch=s.getBranchById(row.branchId);
 return `<section class="sales-page receipt-page"><div class="receipt-actions"><button class="btn btn-secondary" type="button" data-sales-nav="receipts"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Receipts</button><button class="btn btn-primary" type="button" data-print><i data-lucide="printer" aria-hidden="true"></i>Print Receipt</button></div><article class="app-card receipt">${s.mockSettings.logoPath?`<img class="receipt-logo" src="${esc(s.mockSettings.logoPath)}" alt="${esc(s.mockSettings.pharmacyName)} logo">`:''}<h1>${esc(s.mockSettings.pharmacyName)}</h1>${s.mockSettings.receiptHeader?`<p>${esc(s.mockSettings.receiptHeader)}</p>`:''}<p><strong>${esc(branch?.name||'Unavailable Branch')}</strong><br>${esc(branch?.address||'')}${branch?.phone?` &middot; ${esc(branch.phone)}`:''}</p><p>Receipt ${esc(receiptReference(receiptRow||{}))}</p><p>${date(receiptRow?.issuedAt||saleTime(row))} &middot; ${esc(saleReference(row))}</p><div class="receipt-meta"><div><span>Customer</span><strong>${esc(customerName(s,row))}</strong></div><div><span>Processed By</span><strong>${esc(sellerName(s,row))}</strong></div></div><hr>${lines.map(i=>`<div class="receipt-line"><span>${esc(med(s,i.medicineId)?.name||'Medicine')} &times; ${i.quantity}</span><strong>${money(i.lineTotal)}</strong></div>`).join('')}<hr><div class="receipt-line total"><span>Total</span><strong>${money(receiptRow?.totalAmount??row.totalAmount)}</strong></div><p>${esc(row.paymentMethod)} &middot; Paid ${money(row.amountPaid??row.totalAmount)} &middot; Change ${money(row.changeAmount||0)}</p>${s.mockSettings.receiptFooter?`<p>${esc(s.mockSettings.receiptFooter)}</p>`:''}</article></section>`;
}
function render(s,route='pos',id){return route==='history'?history(s):route==='receipts'?receipts(s):route==='receipt'?receipt(s,id):route==='details'?saleDetails(s,id):pos(s);}
const cartFingerprint=()=>cart.map(line=>`${line.medicineId}:${line.quantity}`).join('|');
function releaseCheckout(s,message=''){isSaleProcessing=false;updatePaymentSummary(s,document.getElementById('pageContent'),message);}
function finish(s,root){
 if(isSaleProcessing)return;
 const initial=paymentSummary(s);
 if(!initial.canComplete){updatePaymentSummary(s,root,cart.length?'Cash received must cover the total.':'Your cart is empty.');return;}
 isSaleProcessing=true;
 const fingerprint=cartFingerprint(),checkoutPayment=payment,checkoutAmount=amount,checkoutCustomer=customerId,checkoutPrescription=prescriptionId;
 updatePaymentSummary(s,root);
 let confirmationAccepted=false;
 const confirmationModal=document.getElementById('confirmModal');
 confirmationModal?.addEventListener('hidden.bs.modal',()=>{if(!confirmationAccepted)releaseCheckout(s);},{once:true});
 window.PharmaCareComponents.confirmAction({
  title:'Complete Sale?',message:'This will reduce FEFO batches and create immutable sale, movement and receipt records.',confirmLabel:'Complete Sale',
  onConfirm:()=>{
   if(!isSaleProcessing||confirmationAccepted)return;
   confirmationAccepted=true;
   const latest=paymentSummary(s);
   if(cartFingerprint()!==fingerprint||payment!==checkoutPayment||amount!==checkoutAmount||customerId!==checkoutCustomer||prescriptionId!==checkoutPrescription||!cart.length||latest.insufficientCash){
    releaseCheckout(s,'Sale details changed while confirmation was open. Please review and complete the sale again.');return;
   }
   const selectedCustomer=customerId?s.mockCustomers.find(row=>String(row.id)===String(customerId)):null;
   if(customerId&&(!selectedCustomer||selectedCustomer.status!=='Active')){
    releaseCheckout(s,'The selected customer is no longer active. Choose an active customer or use Walk-in Customer.');return;
   }
   const linkedPrescription=prescriptionId?s.mockPrescriptions.find(row=>String(row.id)===String(prescriptionId)):null;
   if(prescriptionId){
    if(s.mockSales.some(row=>row.status==='Completed'&&String(row.prescriptionId)===String(prescriptionId))){
     releaseCheckout(s,'This prescription already has a completed dispensing sale.');return;
    }
    const prescribedItems=s.mockPrescriptionItems.filter(item=>String(item.prescriptionId)===String(prescriptionId));
    const matchesPrescription=Boolean(linkedPrescription)&&['Pending','Processing'].includes(linkedPrescription.status)&&prescribedItems.length===cart.length&&prescribedItems.every(item=>cart.some(line=>String(line.medicineId)===String(item.medicineId)&&Number(line.quantity)===Number(item.quantity)));
    if(!matchesPrescription||String(linkedPrescription.customerId??'')!==String(customerId??'')){
     releaseCheckout(s,'The prescription dispensing context changed. Return to the prescription and start dispensing again.');return;
    }
   }
   const staged=cart.map(line=>({line,medicine:med(s,line.medicineId),allocations:allocation(s,line.medicineId,line.quantity)}));
   if(staged.some(entry=>entry.medicine?.status!=='Active'||!entry.allocations)){
    releaseCheckout(s,'Stock or medicine status changed. Refresh the cart and try again.');return;
   }
   const now=new Date().toISOString(),saleId=Math.max(0,...s.mockSales.map(x=>x.id))+1,reference=`SAL-${String(saleId).padStart(5,'0')}`,
   saleRow={id:saleId,branchId:s.activeBranchId,customerId:Number(customerId)||null,userId:s.currentUser.id,prescriptionId:Number(prescriptionId)||null,saleReference:reference,reference,saleDate:now,soldAt:now,subtotal:latest.total,totalAmount:latest.total,paymentMethod:payment,amountPaid:latest.paid,changeAmount:latest.change,status:'Completed',items:[]};
   let itemId=Math.max(0,...s.mockSaleItems.map(x=>x.id))+1,linkId=Math.max(0,...s.mockSaleItemBatches.map(x=>x.id))+1,movementId=Math.max(700,...s.mockStockMovements.map(x=>x.id))+1;
   const saleItems=[],batchLinks=[],movements=[],deductions=[];
   staged.forEach(entry=>{
    const item={id:itemId++,saleId,medicineId:entry.medicine.id,quantity:entry.line.quantity,unitPrice:entry.medicine.sellingPrice,lineTotal:entry.line.quantity*entry.medicine.sellingPrice};
    saleItems.push(item);saleRow.items.push(item);
   entry.allocations.forEach(row=>{batchLinks.push({id:linkId++,saleItemId:item.id,medicineBatchId:row.batch.id,quantity:row.quantity});deductions.push(row);movements.push({id:movementId++,branchId:s.activeBranchId,medicineId:entry.medicine.id,medicineBatchId:row.batch.id,userId:s.currentUser.id,movementType:'SALE',direction:'OUT',quantity:row.quantity,referenceType:'Sale',referenceId:saleId,referenceNumber:reference,notes:'Stock issued through FEFO POS sale.',occurredAt:now});});
   });
   // Every record is prepared before any centralized state changes.
   deductions.forEach(row=>{row.batch.quantityRemaining-=row.quantity;});
   s.mockSaleItems.push(...saleItems);s.mockSaleItemBatches.push(...batchLinks);s.mockStockMovements.push(...movements);s.mockSales.push(saleRow);
   const receiptId=Math.max(500,...s.mockReceipts.map(x=>x.id))+1;
   s.mockReceipts.push({id:receiptId,branchId:s.activeBranchId,saleId,receiptNumber:`RCP-${String(receiptId).padStart(5,'0')}`,reference:`RCP-${String(receiptId).padStart(5,'0')}`,issuedBy:s.currentUser.id,issuedAt:now,totalAmount:latest.total});
   if(linkedPrescription){linkedPrescription.status='Dispensed';linkedPrescription.updatedAt=now;}
   s.persist?.();
   cart=[];customerId='';prescriptionId='';payment='Cash';amount='';isSaleProcessing=false;
   window.PharmaCareComponents.showToast('success','Sale completed and receipt generated.');
   window.PharmaCareApp.navigateSales('receipt',receiptId);
  }
 });
}
function preparePrescriptionDispensing(s,id){
 if(!['ADMIN','PHARMACIST'].includes(s.currentRole)||isSaleProcessing)return false;
 const prescription=s.mockPrescriptions.find(row=>String(row.id)===String(id));
 if(!prescription||Number(prescription.branchId)!==Number(s.activeBranchId)||!['Pending','Processing'].includes(prescription.status)){window.PharmaCareComponents.showToast('warning','This prescription is not available for dispensing at this branch.');return false;}
 if(s.mockSales.some(row=>row.status==='Completed'&&String(row.prescriptionId)===String(prescription.id))){window.PharmaCareComponents.showToast('warning','This prescription already has a completed dispensing sale.');return false;}
 const items=s.mockPrescriptionItems.filter(item=>String(item.prescriptionId)===String(prescription.id));
 const customer=prescription.customerId==null?null:s.mockCustomers.find(row=>String(row.id)===String(prescription.customerId));
 if(!items.length){window.PharmaCareComponents.showToast('warning','This prescription has no medicine items to dispense.');return false;}
 if(prescription.customerId!=null&&(!customer||customer.status!=='Active')){window.PharmaCareComponents.showToast('warning','The prescribed customer is no longer active for a new sale.');return false;}
 if(items.some(item=>med(s,item.medicineId)?.status!=='Active')){window.PharmaCareComponents.showToast('warning','One or more prescribed medicines are inactive and cannot be dispensed.');return false;}
 cart=items.map(item=>({medicineId:Number(item.medicineId),quantity:Number(item.quantity)}));customerId=prescription.customerId==null?'':String(prescription.customerId);prescriptionId=String(prescription.id);payment='Cash';amount='';
 window.PharmaCareApp.navigateSales('pos');return true;
}
function resetList(filters){
 filters.query='';filters.payment='all';filters.date='all';filters.from='';filters.to='';filters.page=1;
 if(Object.hasOwn(filters,'status'))filters.status='all';
}
function resetForBranchChange(){
 const hadDraft=cart.length>0||Boolean(prescriptionId);
 cart=[];search='';category='all';payment='Cash';customerId='';prescriptionId='';amount='';isSaleProcessing=false;
 return hadDraft;
}
function refreshList(focusId){
 window.PharmaCareApp.refreshPage();
 if(!focusId)return;
 const control=document.getElementById(focusId);
 control?.focus();
 if(control?.setSelectionRange)control.setSelectionRange(control.value.length,control.value.length);
}
function setListFilter(filters,key,value,focusId){
 filters[key]=value;
 if(key==='date'&&value!=='custom'){filters.from='';filters.to='';}
 if(key==='from'||key==='to')filters.date='custom';
 filters.page=1;
 refreshList(focusId);
}
function bindSalesList(root){
 root.querySelector('#salesSearch')?.addEventListener('input',event=>setListFilter(salesList,'query',event.target.value,'salesSearch'));
 root.querySelector('#salesPayment')?.addEventListener('change',event=>setListFilter(salesList,'payment',event.target.value));
 root.querySelector('#salesStatus')?.addEventListener('change',event=>setListFilter(salesList,'status',event.target.value));
 root.querySelector('#salesDate')?.addEventListener('change',event=>setListFilter(salesList,'date',event.target.value));
 root.querySelector('#salesFrom')?.addEventListener('change',event=>setListFilter(salesList,'from',event.target.value));
 root.querySelector('#salesTo')?.addEventListener('change',event=>setListFilter(salesList,'to',event.target.value));
 root.querySelectorAll('[data-sales-list-action="reset"]').forEach(button=>button.addEventListener('click',()=>{resetList(salesList);refreshList();}));
 root.querySelectorAll('[data-sales-page]').forEach(button=>button.addEventListener('click',()=>{salesList.page=Number(button.dataset.salesPage);refreshList();}));
}
function bindReceiptList(root){
 root.querySelector('#receiptSearch')?.addEventListener('input',event=>setListFilter(receiptList,'query',event.target.value,'receiptSearch'));
 root.querySelector('#receiptPayment')?.addEventListener('change',event=>setListFilter(receiptList,'payment',event.target.value));
 root.querySelector('#receiptDate')?.addEventListener('change',event=>setListFilter(receiptList,'date',event.target.value));
 root.querySelector('#receiptFrom')?.addEventListener('change',event=>setListFilter(receiptList,'from',event.target.value));
 root.querySelector('#receiptTo')?.addEventListener('change',event=>setListFilter(receiptList,'to',event.target.value));
 root.querySelectorAll('[data-receipt-list-action="reset"]').forEach(button=>button.addEventListener('click',()=>{resetList(receiptList);refreshList();}));
 root.querySelectorAll('[data-receipt-page]').forEach(button=>button.addEventListener('click',()=>{receiptList.page=Number(button.dataset.receiptPage);refreshList();}));
 root.querySelectorAll('[data-receipt-view]').forEach(button=>button.addEventListener('click',()=>window.PharmaCareApp.navigateSales('receipt',button.dataset.receiptView)));
 root.querySelectorAll('[data-receipt-print]').forEach(button=>button.addEventListener('click',()=>{
  window.PharmaCareApp.navigateSales('receipt',button.dataset.receiptPrint);
  window.requestAnimationFrame(()=>window.print());
 }));
}
function bind(s,route,id){
 const root=document.getElementById('pageContent');
 root.querySelectorAll('[data-sales-nav]').forEach(b=>b.onclick=()=>window.PharmaCareApp.navigateSales(b.dataset.salesNav,b.dataset.id));
 root.querySelectorAll('[data-sale-details]').forEach(b=>b.onclick=()=>window.PharmaCareApp.navigateSales('details',b.dataset.saleDetails));
 root.querySelector('[data-print]')?.addEventListener('click',()=>window.print());
 if(route==='history'){bindSalesList(root);return;}
 if(route==='receipts'){bindReceiptList(root);return;}
 if(route==='details'){
  const record=resolveSaleAccess(s,id),linkedPrescription=record.sale?.prescriptionId?s.mockPrescriptions.find(item=>String(item.id)===String(record.sale.prescriptionId)):null;
  if(linkedPrescription){
   const list=root.querySelector('.sale-detail-card .sale-detail-list');
   const canOpenPrescription=['ADMIN','PHARMACIST'].includes(s.currentRole);
   list?.insertAdjacentHTML('afterbegin',`<div><dt>Prescription</dt><dd>${canOpenPrescription?`<button class="btn btn-link p-0" type="button" data-sale-prescription="${linkedPrescription.id}">${esc(linkedPrescription.prescriptionReference)}</button>`:esc(linkedPrescription.prescriptionReference)}</dd></div>`);
   root.querySelector('[data-sale-prescription]')?.addEventListener('click',event=>window.PharmaCareApp.navigatePrescription('details',event.currentTarget.dataset.salePrescription));
  }
  root.querySelectorAll('[data-allocation-item]').forEach(button=>button.addEventListener('click',()=>openAllocationModal(s,button.dataset.allocationSale,button.dataset.allocationItem)));
  root.querySelector('[data-sale-receipt]')?.addEventListener('click',event=>window.PharmaCareApp.navigateSales('receipt',event.currentTarget.dataset.saleReceipt));
  root.querySelector('[data-sale-receipt-print]')?.addEventListener('click',event=>{
   window.PharmaCareApp.navigateSales('receipt',event.currentTarget.dataset.saleReceiptPrint);
   window.requestAnimationFrame(()=>window.print());
  });
  return;
 }
 if(route!=='pos')return;
 root.querySelector('#posSearch')?.addEventListener('input',e=>{search=e.target.value;window.PharmaCareApp.refreshPage();});
 root.querySelector('#posCategory')?.addEventListener('change',e=>{category=e.target.value;window.PharmaCareApp.refreshPage();});
 root.querySelectorAll('[data-add]').forEach(b=>b.onclick=()=>{if(isSaleProcessing)return;const medicineId=Number(b.dataset.add),line=cart.find(x=>x.medicineId===medicineId);if(line)line.quantity++;else cart.push({medicineId,quantity:1});window.PharmaCareApp.refreshPage();});
 root.querySelectorAll('[data-qty]').forEach(b=>b.onclick=()=>{if(isSaleProcessing)return;const line=cart.find(x=>x.medicineId===Number(b.dataset.qty)),next=line.quantity+Number(b.dataset.delta);if(next<1)return;if(next>stock(s,line.medicineId)){window.PharmaCareComponents.showToast('warning',`Only ${stock(s,line.medicineId)} saleable units are currently available.`);return;}line.quantity=next;window.PharmaCareApp.refreshPage();});
 root.querySelectorAll('[data-quantity]').forEach(input=>input.onchange=e=>{if(isSaleProcessing)return;const line=cart.find(x=>x.medicineId===Number(e.target.dataset.quantity)),requested=Math.max(1,Math.floor(Number(e.target.value)||1)),available=stock(s,line.medicineId);if(requested>available){window.PharmaCareComponents.showToast('warning',`Only ${available} saleable units are currently available.`);e.target.value=line.quantity;return;}line.quantity=requested;window.PharmaCareApp.refreshPage();});
 root.querySelectorAll('[data-remove]').forEach(b=>b.onclick=()=>{if(isSaleProcessing)return;cart=cart.filter(x=>x.medicineId!==Number(b.dataset.remove));window.PharmaCareApp.refreshPage();});
 root.querySelector('#posCustomer')?.addEventListener('change',e=>{if(!prescriptionId)customerId=e.target.value;});
 root.querySelector('#posPayment')?.addEventListener('change',e=>{if(isSaleProcessing)return;payment=e.target.value;amount='';window.PharmaCareApp.refreshPage();});
 root.querySelector('#posAmount')?.addEventListener('input',e=>{amount=e.target.value;updatePaymentSummary(s,root);});
 root.querySelector('#completeSale')?.addEventListener('click',()=>finish(s,root));
 root.querySelector('#clearSale')?.addEventListener('click',()=>{if(isSaleProcessing)return;const dispensing=Boolean(prescriptionId),prescriptionToReturn=prescriptionId;window.PharmaCareComponents.confirmAction({title:dispensing?'Cancel prescription dispensing?':'Clear current sale?',message:dispensing?'This returns to the prescription without completing a sale. No inventory or prescription status will change.':'This only clears the uncommitted cart. No inventory will change.',confirmLabel:dispensing?'Cancel Dispensing':'Clear Cart',onConfirm:()=>{cart=[];customerId='';prescriptionId='';payment='Cash';amount='';if(dispensing)window.PharmaCareApp.navigatePrescription('details',prescriptionToReturn);else window.PharmaCareApp.refreshPage();}});});
 // Re-run the same payment calculation after every cart-changing render.
 updatePaymentSummary(s,root);
}
return{render,bind,preparePrescriptionDispensing,resetForBranchChange,openAllocationModal,getSaleItemAllocations:saleItemAllocations,getAllocationIntegrity:allocationIntegrity,allocateMedicineByFEFO:allocation,getPaymentSummary:paymentSummary,getAuthorizedSales:visibleSales,getFilteredSales:filteredSales,getAuthorizedReceipts:authorizedReceipts,getFilteredReceipts:filteredReceipts,canViewSale,canViewReceipt,resolveSaleAccess,resolveReceiptAccess,resetSalesFilters:()=>resetList(salesList),resetReceiptFilters:()=>resetList(receiptList)};
})();
