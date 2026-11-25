# iEMS — PCB Job Work ERP & MES: Master Modules User Guide

This operational manual guides factory administrators, production planners, and data operators through configuring and utilizing the **6 Core Master Modules** in the **iEMS (Industrial Electronics Manufacturing Services)** system.

```mermaid
flowchart TD
    C["1. Customer Master (customers.php)"] --> P["6. Part Master (parts.php)"]
    CN["2. Consumables Master (consumables.php)"] --> P
    PR["3. Process Master (processes.php)"] --> P
    TL["4. Tools & Fixtures (tools.php)"] -.-> P
    BN["5. BIN & Carriers (bins.php)"] -.-> P
    
    P --> JC["Next Phase: Job Card & BOM Routing"]
    P --> MES["MES Line Execution & Barcode Scans"]
    P --> INV["Customer Stock & RM Requisition"]
```

---

## 1. Why Master Modules are the Backbone of PCB Job Work

In PCB Assembly (PCBA) and Job Work manufacturing:
- **Zero Raw Material Loss:** Every PCB belongs to a specific customer, requiring dedicated customer inventory locking.
- **Strict Process Gating:** High-reliability boards (SMT, MI, AOI, Wave Solder, FCT, QC) cannot skip steps on the shop floor.
- **Chemical & Consumable Formulations:** Solder paste, flux, and solder bar consumption must be calculated per PCB automatically.
- **Physical Asset Traceability:** SMT Stencils (stroke lifespan) and ESD BINs (physical transport) must be serialized and barcoded.

The **6 Master Modules** define these rules before live Job Cards and Inward Lots are processed.

---

## 2. Recommended Configuration Sequence

To prevent configuration bottlenecks, populate master data in the following logical sequence:

```mermaid
graph LR
    Step1["Step 1: Customers"] --> Step2["Step 2: Consumables"]
    Step2 --> Step3["Step 3: Processes"]
    Step3 --> Step4["Step 4: Tools"]
    Step4 --> Step5["Step 5: BINs"]
    Step5 --> Step6["Step 6: Parts"]
```

1. **Customers Master (`customers.php`):** Base customer accounts and inventory locking policies.
2. **Consumables Master (`consumables.php`):** Solder paste, flux, wire, cleaning solvents.
3. **Processes Master (`processes.php`):** Factory stages, sequence gates, barcode scan rules.
4. **Tools Master (`tools.php`):** Stencils, wave solder pallets, test fixtures, cycle limits.
5. **BINs Master (`bins.php`):** ESD transport containers, tray capacities, QR tracking.
6. **Part Master (`parts.php`):** Final board mapping combining Customer + Processes + Consumable Formulations.

---

## 3. Module-by-Module Operating Instructions

### Module 1: Customers Master (customers.php)
> **Purpose:** Register client OEMs/ODMs who supply raw materials and BOMs for assembly.

#### Key Operations:
- **Add Customer:** Click `+ Add Customer` button (top right).
  - *Customer Code:* Auto-generated (e.g., `CUST2026001`).
  - *Inventory Locking:* Select `Locked (Customer Dedicated Stock)` to ensure materials sent by this customer cannot be accidentally issued to other customers.
  - *GSTIN & Tax Category:* Enter 15-digit GSTIN and state place of supply for automated job work invoicing.
- **Edit Customer:** Click the **Pencil icon** in table actions or from the Quick View drawer.
  - *Account Status:* Set to `Active`, `On Hold`, or `Inactive`.
- **Quick View Drawer:** Click on the **Company Name** or eye icon to review the full 360° customer profile and quick links to parts, BOMs, and stock ledgers.

---

### Module 2: Consumables Master (consumables.php)
> **Purpose:** Manage solder paste, flux, solvent chemicals, and bar alloys consumed during PCBA.

#### Key Operations:
- **Add Consumable:** Click `+ Add Consumable`.
  - *Category:* Select from Solder Paste, Solder Bar, Flux, Solvents, Adhesive.
  - *Auto Code Generation:* Consumable Code automatically sets prefixes (e.g., `CNS-SLP-001` for Solder Paste, `CNS-FLX-001` for Flux).
  - *Unit of Measure (UOM):* Specify `Kg`, `Ltr`, `Grams`, or `Ml`.
  - *Customer Allocation:* Choose `Company Owned / General` for common shopfloor chemicals, or select a specific customer if they supplied dedicated solder alloy.
  - *Storage & Shelf Life:* Set `Refrigerated (2-8°C)` for solder paste with shelf life days (e.g., 180 days).
  - *Min Reorder Level:* Threshold for low-stock automated alerts.

---

### Module 3: Processes Master (processes.php)
> **Purpose:** Define standard manufacturing stages and MES automation rules.

#### Key Operations:
- **Add Process Stage:** Click `+ Add Process Stage`.
  - *Stage Selection:* `SMT` (Surface Mount Floor 1), `MI` (Manual Insertion Floor 2), `QC` (Inspection/Testing), or `Packing`.
  - *Sequence Order:* Standard sequence number (1–20) defining default plant flow.
  - *MES Enforcement Checkboxes:*
    - **Mandatory Step:** When checked, MES software blocks an operator from proceeding to subsequent stages if this stage is skipped.
    - **Requires Barcode Scan Event:** Station requires operator to scan PCB 2D DataMatrix serial barcode before starting.
    - **Machine Integrated Station:** Linked to automated machinery (e.g., Pick & Place, Reflow Oven, AOI, Wave).

---

### Module 4: Tools & Fixture Master (tools.php)
> **Purpose:** Track SMT laser stencils, wave pallets, and test jigs with lifespan cycle tracking.

#### Key Operations:
- **Add Tool / Asset:** Click `+ Add Tool Asset`.
  - *Tool Type:* SMT Stencil, Wave Pallet, FCT Test Jig, ICT Fixture.
  - *Customer & Part Mapping:* Assign to a specific Customer and Part Number or mark as `Universal / Multi-Part`.
  - *Cycle Lifespan Tracking:*
    - *Initial Stroke Count:* Starts at `0`.
    - *Max Lifespan Cycles:* E.g., `50,000` strokes for laser stencils.
    - *Maintenance Interval:* E.g., `10,000` cycles for aperture cleaning and tension re-checking.
  - *Rack Location:* Specify exact cabinet slot (e.g., `Stencil Rack A-01`) for quick shopfloor retrieval.

---

### Module 5: BIN & Carrier Master (bins.php)
> **Purpose:** Manage physical ESD magazines, partitioned bins, and carrier trays used to transport boards.

#### Key Operations:
- **Add BIN Container:** Click `+ Add BIN / Tray`.
  - *BIN Type:* `Own BIN` (Factory reusable tray) or `Customer BIN` (Customer dedicated packaging).
  - *Capacity (Pcs):* Maximum PCBs the bin safely holds (e.g., 50 pcs).
  - *Operational Status:* Tracks real-time physical condition (`Available`, `Occupied`, `In-Transit`, `Maintenance`).
  - *QR / Barcode String:* Scannable barcode string printed on physical bin label (Zebra ZD421 ready).
- **Physical Barcode Scanning:** Scanning this QR code at any shopfloor station automatically tells MES what boards and quantity are currently inside.

---

### Module 6: Part Master (parts.php)
> **Purpose:** The master hub combining PCB Motherboard details, multi-stage routing, and consumable formulations.

#### Key Operations:
1. **Header Identification:**
   - Select Customer from searchable dropdown.
   - Enter Customer Part Number, Description, and Motherboard Panel Name.
   - Set Packaging Type and Pack Size per BIN.
   - Configure Routing Flags: `SMT Required`, `MI Required`, `QC Approval Required`.
2. **Manufacturing Process Routing (2–20 Stages):**
   - Click `+ Add Process Stage` to add or reorder routing.
   - Choose Stage and standard Process from searchable dropdown.
   - Configure mandatory gates and barcode scan requirements per stage.
3. **Consumables Formula Mapping (Per PCB):**
   - Click `+ Add Consumable Formula`.
   - Select chemical/alloy (e.g., Solder Paste SAC305).
   - Enter precise consumption per PCB (e.g., `0.0025 Kg`).
   - *Impact:* When an order for 1,000 PCBs is created, the system automatically reserves `2.5 Kg` of solder paste from inventory!

---

## 4. Universal Features Across All Masters

| Feature | How to Use |
| :--- | :--- |
| **Searchable Dropdowns** | Click any dropdown or press <kbd>Space</kbd>/<kbd>Enter</kbd>. Type keywords to instantly filter options. Use <kbd>↓</kbd>/<kbd>↑</kbd> arrows and press <kbd>Enter</kbd> to select. Press <kbd>Esc</kbd> to close. |
| **Quick View Drawer** | Click on any entity code or name to slide open full specifications, ownership, and technical parameters without leaving the page. |
| **Instant Edit from View** | Click the `Edit [Entity]` button in the drawer footer to immediately switch from viewing to editing. |
| **Search & Filters** | Use the top filter bar to instantly filter by status, type, stage, or customer. Filters operate in real-time. |
| **CSV Bulk Import** | Click `Import CSV` on any master page to download the sample CSV template, fill records in Excel, and bulk upload hundreds of items at once. |
| **Export to CSV** | Click `Export CSV` to download the active filtered dataset for audits and inventory counts. |
| **Batch Operations** | Select row checkboxes to reveal the Bulk Actions toolbar for bulk status activation or deletion. |

---

## 5. Next Steps in the PCB Job Work Flow

With all 6 Master Modules configured, the system is primed for the transactional workflow:
1. **Material Inward & GRN:** Receiving raw components and bare PCBs against Customer Master codes into designated BINs.
2. **Job Card Generation:** Auto-populating process routing and chemical formulas directly from Part Master.
3. **MES Shopfloor Execution:** Barcode tracking at each station validated against Process Master sequence rules.
