# iEMS — PCB Manufacturing ERP + MES Portal User Guide (Step-by-Step)

Yeh document aapko **bilkul shuru (clean database)** se lekar end-to-end **Material Issue & Return** tak portal ko use karne ka exact order aur har step ka tareeka batata hai.

> **Important Rule:** Portal me har module pichle module par depend karta hai. Isliye neeche diye gaye **Step 1 se Step 13** ke order me hi data entry karein.

---

## Phase 1: Masters Setup (Sabse Pehle Yeh Banayein)

### Step 1: Customers (`customers.php`)
- **Menu:** `Masters → Customers`
- **Kya karna hai:** Apne clients/customers add karein (jinke liye PCB job work karna hai).
- **Example:** `Apex Embedded Electronics`, Contact, GSTIN, Address.
- **Kyun zaroori hai:** Customer-locked inventory, BOM, Customer PO, aur Material Inward sabhi me Customer select hota hai.

### Step 2: Rack Master (`racks.php`) & BIN Master (`bins.php`)
- **Menu:** `Masters → Rack Master` aur `Masters → BIN Master`
- **Kya karna hai:**
  - **Racks:** Store ke racks/locations banayein (e.g., `RACK-A1`, `RACK-B1`) aur unka **Rack Barcode/QR** print karein.
  - **BINs:** Material handling bins/crates banayein (e.g., `BIN-01`, `BIN-02`).
- **Kyun zaroori hai:** `Put-away` karte waqt Batch QR ke sath **Rack QR** scan karna zaroori hota hai.

### Step 3: Consumables (`consumables.php`) & Process Library (`processes.php`)
- **Menu:** `Masters → Consumables` aur `Masters → Process Library`
- **Kya karna hai:**
  - **Consumables:** Production me use hone wale consumables add karein (e.g., `Solder Paste`, `Wave Solder Flux`, `IPA`, `Stencil Wipes`) with UOM (`Kg`, `Ltr`, `Nos`, `Gms`).
  - **Processes:** Manufacturing steps add karein (e.g., `SMT Pick & Place`, `Reflow Soldering`, `AOI`, `Wave Soldering`, `Manual Insertion`, `Final Testing`).

### Step 4: Tools & Jigs (`tools.php`) *(Optional for RM flow, zaroori for Production)*
- **Menu:** `Masters → Tools & Jigs`
- **Kya karna hai:** Stencils, Fixtures, Wave Pallets, Test Jigs add karein.

### Step 5: Part Master (`parts.php`)
- **Menu:** `Masters → Part Master`
- **Kya karna hai:** Apne **Finished PCB / Assembly** aur/ya **Components** add karein, aur Part ke sath uske **Processes** aur **Consumables** link karein.
- **Note:** Jab BOM banayenge tab PCB Part aur Components yahin se pick honge (ya BOM me component items use honge).

---

## Phase 2: BOM, QC Approval & Customer PO

### Step 6: Customer BOM & ECN (`bom.php`)
- **Menu:** `BOM & Orders → Customer BOM & ECN`
- **Kya karna hai:**
  1. Customer aur Finished PCB Part select karein.
  2. Har component aur consumable add karein aur **Qty per PCB** dalein (e.g., Resistor = `4`, MOSFET = `4`, Flux = `0.001 Ltr`).
  3. BOM save karein (initial status `Draft` / `Pending QC` hoga).
  4. Agar baad me BOM change ho to **ECN (Engineering Change Note)** se revision (`R01`, `R02`...) banayein.

### Step 7: BOM QC Approval (`bom_qc.php`) ⚠️ *Mandatory*
- **Menu:** `Quality → BOM QC Approval`
- **Kya karna hai:** Pending BOM ko open karke **Approve** karein.
- **Kyun zaroori hai:** Jab tak BOM `Approved` nahi hoga, tab tak woh **Customer PO** aur **RM Requisition** me show nahi hoga.

### Step 8: Customer POs (`customer_pos.php`)
- **Menu:** `BOM & Orders → Customer POs`
- **Kya karna hai:** Customer ka Purchase Order enter karein — PO Number, Date, **Approved BOM**, aur **Order Qty** (kitne PCBs banane hain).

---

## Phase 3: Material Inward, IQC, Barcode & Store Put-away

### Step 9: Material Inward / GRN (`inward.php`)
- **Menu:** `Inventory (RM) → Material Inward (GRN)`
- **Kya karna hai:** Jab customer ya vendor se Raw Material factory me aaye:
  1. New GRN / Inward banayein (`Customer`, `PO` optional, `Invoice/Challan No`).
  2. Aaye hue components/consumables aur unki **Received Qty** add karein.
  3. **Stock Ownership:** Customer-locked rakhna hai ya Open/General stock, yeh select karein.

### Step 10: IQC Inspection (`iqc.php`)
- **Menu:** `Quality → IQC Inspection`
- **Kya karna hai:** Inward aaye hue material ki quality check karein:
  - Har item ke liye **Accepted Qty**, **Rejected Qty** (agar kharab hai) enter karke IQC submit karein.
  - Sirf **IQC Accepted Qty** hi aage store stock me jayegi.

### Step 11: Batch Barcodes (`batch_barcodes.php`)
- **Menu:** `Quality → Batch Barcodes`
- **Kya karna hai:** IQC pass hue items ke liye **Batch / Reel Barcode (QR)** generate aur print karein (e.g., `BAT-...`).
- **Kyun zaroori hai:** Put-away, RM Issue, aur Material Return teeno kaam **Batch QR scan** karke hi hote hain.

### Step 12: Rack Put-away (`putaway.php`)
- **Menu:** `Inventory (RM) → Rack Put-away`
- **Kya karna hai:**
  1. Batch ka QR/Barcode scan karein.
  2. Store ka **Rack QR/Barcode** scan karein jahan material rakhna hai.
  3. Confirm karein — iske baad batch ka status **`in_stock`** ho jayega aur `Stock Ledger` me available dikhne lagega.

### Check Live Stock anytime: Stock Ledger (FIFO) (`stock_ledger.php`)
- **Menu:** `Inventory (RM) → Stock Ledger (FIFO)`
- **Yahan kya dikhega:**
  - Har batch ka live balance, Rack location, Customer Lock, aur **FIFO order** (sabse purana batch sabse upar).
  - Neeche **Movement History** me har `INWARD`, `PUTAWAY`, `RM_ISSUE`, `RETURN` (Restock), aur `SCRAP` ka full audit log dikhega.

---

## Phase 4: Production Kitting (RM Issue) & Material Return

### Step 13: RM Requisition & Issue (`rm_requisition.php`)
- **Menu:** `Production (MES) → RM Requisition`
- **Do steps me kaam hota hai:**
  1. **Create Requisition (Production Team):**
     - `Customer PO` (optional), `Approved BOM`, `Target PCB Qty`, aur `Target Production Floor` (`SMT Line` / `MI Line`) select karein.
     - Neeche `Required` vs `In Store` stock dikhega.
     - `Create RM Requisition` click karne par `REQ-001` **`Pending Issue`** status me ban jayegi *(abhi stock deduct nahi hoga)*.
  2. **Scan & Issue RM (Store Team):**
     - List me `Scan & Issue RM` button dabayein.
     - FIFO ke hisaab se Batch QR scan karein aur Issue Qty enter karke issue karein.
     - Jaise hi issue hoga, `ve_stock_batches` se qty minus hogi aur `Stock Ledger` me `RM_ISSUE` entry ban jayegi.

### Step 14: Material Return / MRN (`material_return.php`)
- **Menu:** `Inventory (RM) → Material Return (MRN)`
- **Kya karna hai:** Production complete hone ke baad jo bacha hua ya damaged material floor se Store wapas aaye:
  1. Sabse pehle **Batch QR/Barcode scan** karein (tabhi return details khulengi).
  2. Total Return Qty me se batayein:
     - **Restock Qty (Good):** Kitna wapas `in_stock` me rakhna hai.
     - **Scrap Qty (Damaged/Wastage):** Kitna scrap karna hai.
  3. Submit karne par Good qty wapas batch me add ho jayegi aur Scrap qty alag se `Stock Ledger` me record ho jayegi.

---

## Quick Checklist (Shorter Summary)
1. **Masters:** `Customers` → `Racks` & `BINs` → `Consumables` & `Processes` → `Parts`
2. **Engineering & Order:** `Customer BOM` → `BOM QC Approval` → `Customer PO`
3. **Store Inward:** `Material Inward (GRN)` → `IQC Inspection` → `Batch Barcodes` → `Rack Put-away`
4. **Production & Return:** `RM Requisition (Create)` → `Scan & Issue RM` → `Material Return (Restock / Scrap)`
5. **Tracking:** `Stock Ledger (FIFO)` par har movement aur balance check karein.
