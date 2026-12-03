# IntegralEMS (iEMS) — Complete Portal User Manual

Welcome to the **IntegralEMS (iEMS)** User Manual. This complete, step-by-step guide is designed for factory staff, storekeepers, engineers, quality inspectors, production operators, dispatch teams, and administrators. Everything is laid out in one continuous guide with live screenshots and exact field/CSV references.

---

## 1. End-to-End Portal Workflow

```mermaid
flowchart LR
    A["1. Masters Setup"] --> B["2. BOM & QC Approval"]
    B --> C["3. Customer POs"]
    C --> D["4. Material Inward & IQC"]
    D --> E["5. Barcodes & Put-away"]
    E --> F["6. RM Requisition & Issue"]
    F --> G["7. Production & MES"]
    G --> H["8. PDI Inspection"]
    H --> I["9. Packing & FG Store"]
    I --> J["10. Delivery Challan & Reports"]
```

---

## 2. Logging In & Using the Dashboard

1. Open the portal URL in your browser, enter your **Username** and **Password**, and click **Login**.
2. After signing in, the **Dashboard** opens automatically, showing live operational KPIs, RM stock status, pending approvals, and production progress.
3. Use the **Left Sidebar** to navigate between modules. You will only see menus enabled for your assigned user role.

![IntegralEMS Dashboard](docs/images/01_dashboard.png)

---

## 3. How to Perform Common Actions

### 3.1 How to Add a New Record
1. Open the target page (for example, **Masters -> Customers**).
2. Click the black primary button in the top-right corner (e.g., **+ Add Customer**, **+ New BOM**, **+ New Material Inward**).
3. A slide-over form drawer opens from the right.
4. Fill in all required fields. System codes (such as Customer Code, BOM Code, Inward No, or Requisition No) are auto-generated when left blank.
5. Click **Save** at the bottom of the drawer. A confirmation notification appears and the table refreshes.

![Add Customer Drawer](docs/images/08_add_customer.png)

### 3.2 How to View, Edit, or Delete a Single Record
On the right side of every table row under **Actions**:
- **View (Eye Icon)**: Opens the read-only Quick View drawer showing full record details, plus **Edit** or **Print** buttons where applicable.
- **Edit (Pencil Icon)**: Opens the form drawer pre-filled with existing data. Modify the fields and click **Save**.
- **Delete (Trash Icon)**: Prompts for confirmation and removes the record. *(If the record is linked to live stock, BOMs, or active transactions, the system blocks deletion and shows a warning.)*

![Customer Quick View Drawer](docs/images/11_view_customer.png)

### 3.3 How to Use Bulk Actions (Mark Active, Export Selected, Delete Selected)
On Masters pages (**Customers**, **Part Master**, **Items**, **Process Library**, **BIN Master**, **Rack Master**, **FG Rack Master**, **Tools & Jigs**):
1. Tick the **checkbox** on the left of each row you want to select (or tick the **header checkbox** to select all visible rows).
2. The dark **Bulk Actions Bar** appears above the table:
   - **Mark Active**: Marks all selected records as `Active`.
   - **Export Selected**: Downloads a CSV containing only the checked rows.
   - **Delete Selected**: Prompts for confirmation, then deletes selected rows (rows with live stock or dependencies are safely skipped).
   - **Clear**: Unchecks all rows and hides the bar.

![Bulk Actions Bar](docs/images/10_bulk_actions.png)

### 3.4 How to Import Data from CSV
On Import-enabled pages (**Customers**, **Part Master**, **Items**, **Process Library**, **BIN Master**, **Tools & Jigs**, **Customer BOM & ECN**, **Customer POs**, **Material Inward**):
1. Click **Import** in the top-right action bar.
2. Click **Download Sample CSV Template** inside the drawer to get the exact column headers.
3. Fill your data in Excel/CSV and save as `.csv`.
4. Drag and drop the `.csv` file into the upload box (or click to browse).
5. Click **Upload & Import**. The status box shows how many records were **Created**, **Updated**, or **Skipped**.

![Import Customers CSV Drawer](docs/images/09_import_customers.png)

### 3.5 How to Filter Data, Export Filtered CSV, and Print A4
Every table page includes a **Filter Bar** above the table:
1. **Search Box**: Type any code, part number, customer name, PO number, or keyword for instant filtering.
2. **Dropdown Filters**: Filter by Customer, Status, Category, Zone, or Type.
3. **Date Filter (`From` / `To` / `All` / `Today`)**: On date-based pages, records default to **Today**. Click **All** to view all dates, or **Today** to switch back.
4. **Reset**: Clears all active filters.
5. **Export** *(right side of Filter Bar)*: Exports **only the currently filtered rows** to CSV. *(The top-bar **Export CSV** button remains available for the page's full export.)*
6. **Print A4** *(right side of Filter Bar)*: Opens a formatted **A4 Print Sheet** containing **only the currently filtered rows**, with the **IntegralEMS** logo/header, print date/time, total count, and applied filters summary.

![Customers Overview & Filter Bar](docs/images/02_customers.png)

---

## 4. CSV Import Column Reference

Use these exact column headers (or download the Sample CSV Template directly from each Import drawer):

| Page | Expected CSV Columns |
| :--- | :--- |
| **Customers** | `Customer Code`, `Customer Name`, `Customer Group`, `Account Status`, `Billing Currency`, `Contact Person`, `Designation`, `Phone`, `Email`, `GSTIN`, `PAN`, `Tax Category`, `Place Of Supply`, `Address Line 1`, `City`, `State`, `Pincode`, `Country`, `Remarks` |
| **Part Master** | `Customer Code`, `Part Number`, `Part Name`, `Motherboard Name`, `BOM Version`, `Process Count`, `SMT Required`, `MI Required`, `Packing Type`, `Pack Size`, `Status`, `Remarks` |
| **Items** | `Consumable Code`, `Consumable Name`, `Category`, `UOM`, `Customer Code`, `Min Reorder Level`, `Storage Condition`, `Shelf Life Days`, `Status`, `Remarks` |
| **BIN Master** | `BIN Code`, `BIN Name`, `BIN Type`, `Customer Code`, `Capacity Pcs`, `Current Status`, `Current Location`, `Status`, `Remarks` |
| **Customer BOM & ECN** | `Part Number`, `BOM Code`, `ECN Version`, `Item Type` (`bom` or `related`), `Item Code`, `Item Name`, `Category`, `MPN / Spec`, `Designators`, `Qty Per PCB`, `UOM`, `Mount Side`, `Remarks` |
| **Customer POs** | `PO Number`, `Customer Code`, `PO Date`, `Due Date`, `Priority`, `Part Number`, `BOM Code`, `Order Qty`, `Schedule Date`, `Remarks` |
| **Material Inward** | `Inward No`, `Customer Code`, `Challan No`, `Challan Date`, `Inward Date`, `PO Number`, `Vehicle No`, `Transporter`, `Item Code`, `Item Name`, `Category`, `MPN / Spec`, `Lot / Batch No`, `Reels`, `Challan Qty`, `Received Qty`, `UOM`, `Expiry Date`, `Remarks` |

---

## 5. Step-by-Step Department Operations

### Step 1: Masters Setup (`Masters` Menu)
Configure foundational data before creating BOMs or POs:
- **Customers**: Company name, GSTIN, territory, contact, and `Inventory Locked` policy.
- **Part Master**: Customer PCB Part Numbers, revisions, and `SMT` / `MI` / `Approval` flags.
- **Items**: All Components and Consumables with UOM, reorder level, and shelf life.
- **Process Library**: Manufacturing stages (e.g., `SMT`, `Reflow`, `AOI`, `MI`, `Testing`).
- **BIN Master / Rack Master / FG Rack Master**: Storage BINs, RM Store racks, and FG Store racks.
- **Tools & Jigs**: Stencils, fixtures, and jigs.

---

### Step 2: Creating BOMs (Main & Related Items) & QC Approval (`BOM & Orders` & `Quality`)

1. Open **BOM & Orders -> Customer BOM & ECN**.

![BOM List Overview](docs/images/03_bom.png)

2. Click **+ New BOM**:
   - Select **Part Number** (`BOM Code` auto-generates, e.g., `BOM-001`).
   - Enter **ECN Version** (default `R01`) and **ECN Reason**.
   - **Bill of Materials Line Items**: Add primary components/consumables (`MPN / Spec`, `Designators`, `Qty/PCB`, `UOM`, `Mount Side`).
   - **Related Items (Components / Consumables)**: Add alternate/substitute items that can replace main items during production if store stock is low.
   - Click **Save BOM**.

![New BOM Drawer](docs/images/12_new_bom.png)

3. **Bulk Import BOMs**: Click **Import** in the top bar to upload multiple BOMs via CSV (`Item Type` = `bom` or `related`). QC Locked BOMs are automatically skipped to protect approved revisions.

![Import BOMs CSV Drawer](docs/images/13_import_bom.png)

4. **QC Approval**: Go to **Quality -> BOM QC Approval**, inspect the pending BOM, and click **Approve & Lock**.
   - *Note:* Locked BOMs cannot be edited directly. Create a new revision from **BOM & Orders -> BOM ECN** whenever changes are needed.

---

### Step 3: Creating Customer Purchase Orders (`BOM & Orders -> Customer POs`)

1. Open **BOM & Orders -> Customer POs**.

![Customer POs Overview](docs/images/17_customer_pos.png)

2. Click **+ New Customer PO** (or **Import** for bulk CSV upload):
   - Enter **PO Number**, **Customer**, **PO Date**, **Due Date**, and **Priority**.
   - Add one or more **Part Number** rows with **BOM Code**, **Order Qty**, and **Schedule Date**, then click **Save**.

![New Customer PO Drawer](docs/images/18_new_customer_po.png)

---

### Step 4: Material Inward, IQC, Batch Barcodes & Put-away (`RM Store` & `Quality`)

1. **Material Inward (`RM Store -> Material Inward`)**:
   - Click **+ New Material Inward** when customer material arrives (or use **Import** in the top bar for CSV upload).
   - Select **Customer**, optional **PO Number**, and enter **Challan No**, **Challan Date**, **Vehicle No**, and **Transporter**.
   - Add received items (**Item**, **Lot / Batch No**, **Reels**, **Challan Qty**, **Received Qty**, **Expiry Date**) and save.

![Material Inward Overview](docs/images/04_inward.png)

![New Material Inward Drawer](docs/images/19_new_inward.png)

2. **IQC Inspection (`Quality -> IQC Inspection`)**:
   - Inspect pending inwards and enter **Passed Qty** and **Rejected Qty**.

![IQC Inspection](docs/images/20_iqc.png)

3. **Batch Barcodes (`Quality -> Batch Barcodes`)**:
   - Generate and print barcode/QR labels for IQC-approved batches and attach them to reels/boxes.

![Batch Barcodes](docs/images/21_batch_barcodes.png)

4. **Rack Put-away (`RM Store -> Rack Put-away`)**:
   - Assign approved batches to RM Store rack locations.

![Rack Put-away](docs/images/22_putaway.png)

---

### Step 5: RM Requisition & Material Issue (`Production` & `RM Store`)

1. Open **Production -> RM Requisition**.

![RM Requisition Overview](docs/images/05_rm_requisition.png)

2. Click **+ New RM Requisition**:
   - Select the **Customer PO** (or **Direct BOM**), choose **Target Floor**, and enter **Target PCB Qty**.
   - Two tables load automatically: **Required Components & Store Stock Check** (Main items) and **Related Items (Components / Consumables)**.
   - Use the **Checkbox** to uncheck any short main item and check an alternate item in **Related Items**.
   - Check **In Store** (live store balance) and **In Prod** (quantity already issued to production for that customer).
   - Edit the **Required** quantity directly if needed, then save and print the **Request Letter**.

![Create RM Requisition Drawer](docs/images/14_create_requisition.png)

3. **Material Issue (`RM Store -> Material Issue`)**:
   - Store staff issues batches against the pending requisition to the production floor.

![Material Issue](docs/images/23_rm_issue.png)

4. **Material Return & Stock (`RM Store`)**:
   - Use **Material Return** to return unused material to store, and **Customer RM Stock** / **Stock Ledger** for live balances and movement history.

---

### Step 6: Production Floor, MES Station & Rework (`Production`)

1. **SMT Floor 1** & **MI Floor 2**: Record floor-level production entries.
2. **MES Station (`Production -> MES Station`)**:
   - Monitor job card progress across stages, view stage logs, or print the **MES Production Report**.

![MES Station Overview](docs/images/06_mes_station.png)

   - Click **Scan Job Card** to log **OK**, **Rework**, and **Reject/Scrap** quantities per stage.

![MES Scan Job Card Drawer](docs/images/15_mes_scan.png)

3. **Rework & Rejection**: Process units in the rework queue and mark them **OK** or **Scrap** after repair.

---

### Step 7: Pre-Dispatch Inspection (`Quality -> PDI Inspection`)

1. Open **Quality -> PDI Inspection** and click **Scan Job Card for PDI**.
2. Record final **Passed Qty**, **Rejected Qty**, and inspector details, and print the **PDI Report** if needed.

![PDI Inspection](docs/images/24_pdi.png)

---

### Step 8: Packing Station, BIN Tracking & FG Store (`Packing & FG`)

1. **Packing Station**: Click **Scan PDI & Pack FG** to pack PDI-passed PCBs into BINs and print BIN labels or the A4 Packing List.

![Packing Station](docs/images/25_packing.png)

2. **BIN Tracking**: Check live BIN status (`Available` / `Occupied`) and click **Scan BIN Return** when empty BINs return from customers.

![BIN Tracking](docs/images/26_bin_tracking.png)

3. **FG Store**: View packed FG lots by rack and use **Move Rack** to relocate BINs across FG Racks.

![FG Store](docs/images/27_fg_store.png)

---

### Step 9: Dispatch & Gate Pass (`Dispatch & Gate Pass`)

1. **Delivery Challan**:
   - Open **Dispatch & Gate Pass -> Delivery Challan** and click **Create Delivery Challan**.

![Delivery Challan Overview](docs/images/07_delivery_challan.png)

   - Select **Customer** and packed FG lots, enter **Invoice No**, **Vehicle No**, and **Transporter**, then save.
   - Print the **Delivery Challan** and **Loading Receipt (A4)** from the row actions.

![Create Delivery Challan Drawer](docs/images/16_create_dc.png)

2. **Returnable Gate Pass (RGP)**: Issue returnable items/BINs/tools and record **Receive Return** when returned.
3. **Non-Returnable Gate Pass (NRGP)**: Issue and print non-returnable gate passes.

---

### Step 10: Reports & User Settings (`Reports & MIS` & `Settings`)

- **Customer Stock Report**: Consolidated customer-wise RM + WIP + FG stock with A4 print.
- **Production Yield**: Daily and job-wise OK vs. Rework vs. Rejection yield report.
- **Process Loss Report**: Stage-wise scrap and loss breakdown.
- **RGP Register**: Tracks open and overdue returnable gate passes.
- **Users & Roles (`Settings -> Users & Roles`)**: Create user accounts, assign roles, and control page-level permissions.

![Users & Roles](docs/images/28_users_roles.png)

---

## 6. Status Lifecycle Reference

| Module | Status Badge | Meaning |
| :--- | :--- | :--- |
| **BOM** | `Pending QC` -> `QC Approved` | Waiting for Quality review -> Approved & Locked for production use. |
| **Material Inward** | `Pending IQC` -> `IQC Completed` | Waiting for Incoming QC -> Inspected and ready for barcodes/put-away. |
| **RM Requisition** | `Pending Issue` -> `Partial Issued` -> `Issued` | Waiting for store issue -> Partially issued -> Fully issued to floor. |
| **MES Production** | `Not Started` -> `In Progress` -> `Completed` | Stage-wise OK/Rework/Scrap tracking status. |
| **Packing / FG** | `In FG Store` -> `Partial Disp` -> `Dispatched` | Packed in FG Rack -> Partially dispatched -> Fully dispatched via DC. |
| **RGP** | `Out` -> `Partial` -> `Returned` | Sent outside -> Partially returned -> Fully returned. |

---

## 7. Common Validations & Troubleshooting

- **"This BOM is QC Approved & Locked"**: Approved BOMs cannot be edited directly. Open **BOM & Orders -> BOM ECN** and create a new ECN Revision (`R02`, etc.).
- **"Cannot delete Rack / BIN / PO / Inward"**: Records with live stock, recorded production/dispatch, or completed IQC/GRN are protected from deletion to preserve audit integrity.
- **CSV Import Skips Rows**: Ensure required columns (`Part Number` for BOMs, `PO Number` + `Part Number` + `Order Qty > 0` for POs, `Customer Code` + `Challan No` for Inward) are filled and match existing Master codes.
- **Date Filter Hides Older Records**: Pages with dates default to **Today**. Click **All** in the filter bar to view older records.

---

## 8. Field-by-Field Form Reference (Core Screens)

Use this reference when filling out forms in the portal:

### 8.1 Add / Edit Customer (`Masters -> Customers`)
| Field | Requirement | Notes / Example |
| :--- | :--- | :--- |
| **Customer Code** | Auto / Optional | Auto-generated (e.g., `CUST-001`) if left blank. |
| **Company / Customer Name** | Required | Legal company name (e.g., `Acme Electronics Pvt. Ltd.`). |
| **Customer Group / Territory** | Optional | Domestic / Export / Region. |
| **Contact Person / Phone / Email** | Recommended | Primary point of contact for POs & dispatch. |
| **GSTIN / PAN / Place of Supply** | Optional / Tax | Used on Delivery Challans & Gate Passes. |
| **Inventory Locked** | Policy | Controls whether customer RM stock is strictly isolated per customer. |

### 8.2 New BOM (`BOM & Orders -> Customer BOM & ECN`)
| Field | Requirement | Notes / Example |
| :--- | :--- | :--- |
| **Part Number** | Required | Select from existing Part Master. |
| **BOM Code** | Auto / Optional | Auto-generated (e.g., `BOM-001`) if left blank. |
| **ECN Version** | Required | Default `R01` for initial release; `R02`, `R03` for revisions. |
| **ECN Reason** | Recommended | Reason for BOM creation or revision. |
| **Bill of Materials Line Items** | Required (min 1) | Component/Consumable, MPN/Spec, Designators (`R1, R2`), `Qty/PCB`, `UOM`, `Mount Side` (`TOP`/`BOT`). |
| **Related Items** | Optional | Alternate/substitute components or consumables for the same part. |

### 8.3 New Customer PO (`BOM & Orders -> Customer POs`)
| Field | Requirement | Notes / Example |
| :--- | :--- | :--- |
| **PO Number** | Required | Customer's Purchase Order number (must be unique). |
| **Customer** | Required | Select the customer placing the order. |
| **PO Date / Due Date** | Required / Optional | Order date and committed delivery date. |
| **Priority** | Optional | `Normal`, `High`, or `Urgent`. |
| **Line Items** | Required (min 1) | Select **Part Number**, linked **BOM Code**, **Order Qty**, and optional **Schedule Date**. |

### 8.4 New Material Inward (`RM Store -> Material Inward`)
| Field | Requirement | Notes / Example |
| :--- | :--- | :--- |
| **Inward No** | Auto / Optional | Auto-generated (e.g., `INW-001`) if left blank. |
| **Customer** | Required | Customer supplying the raw material. |
| **Linked PO** | Optional | Link to an open Customer PO if applicable. |
| **Challan No / Challan Date** | Required | Customer's delivery challan or invoice reference. |
| **Vehicle No / Transporter** | Optional | Gate entry logistics details. |
| **Item Rows** | Required (min 1) | Item, Category, MPN, `Lot/Batch No`, `Reels`, `Challan Qty`, `Received Qty`, `UOM`, `Expiry Date`. |

### 8.5 Create RM Requisition (`Production -> RM Requisition`)
| Field | Requirement | Notes / Example |
| :--- | :--- | :--- |
| **Requisition No** | Auto / Optional | Auto-generated (e.g., `REQ-001`) if left blank. |
| **Customer PO / BOM** | Required | Select PO (auto-fills BOM & Qty) or choose Direct BOM. |
| **Target Floor** | Required | e.g., `SMT Floor 1` or `MI Floor 2`. |
| **Target PCB Qty** | Required | Number of PCBs to produce (auto-calculates Required qty). |
| **Item Checkboxes & Required Qty** | Required (min 1) | Check/uncheck Main vs. Related items; edit **Required** qty directly if needed. |

---

## 9. Additional Operational Screens (Detailed Guide)

### 9.1 BOM ECN (`BOM & Orders -> BOM ECN`)
1. Open **BOM & Orders -> BOM ECN** when an approved/locked BOM needs a change.
2. Select the existing BOM and click **Create ECN Revision**.
3. Update the **ECN Version** (e.g., `R02`), enter the **ECN Reason**, adjust line items or related items, and save.
4. The new revision goes to **Quality -> BOM QC Approval** for approval and locking.

### 9.2 Floor Operations (`Production -> SMT Floor 1` & `MI Floor 2`)
1. Open the respective floor screen (**SMT Floor 1** or **MI Floor 2**).
2. View job cards assigned to that floor and verify issued raw material availability.
3. Log floor-level production output and pass batches to the next stage in **MES Station**.

### 9.3 Material Return (`RM Store -> Material Return`)
1. Open **RM Store -> Material Return** when excess or unused components/reels come back from the production floor.
2. Click **+ New Material Return**, select the **Customer** and **Requisition / Job Card** (or Item & Batch).
3. Enter the **Returned Qty** and **Condition** (`Good` / `Damaged`), then save to add usable stock back into the RM Store ledger.

### 9.4 RM RGP & RM NRGP (`RM Store -> RM RGP` / `RM NRGP`)
- Use **RM RGP** when sending raw material or customer-supplied items outside for temporary job work/testing that will return.
- Use **RM NRGP** when returning rejected/scrap raw material permanently to the customer or vendor.

### 9.5 Dispatch Gate Passes (`Dispatch & Gate Pass -> RGP` / `NRGP`)
1. **RGP (Returnable Gate Pass)**:
   - Click **Create RGP**, enter **Party Name**, **Purpose**, **Expected Return Date**, and add items/BINs/tools.
   - When items return, open the RGP and click **Receive Return** to record returned quantities (`Out` -> `Partial` -> `Returned`).
2. **NRGP (Non-Returnable Gate Pass)**:
   - Click **Create NRGP**, enter **Party Name**, **Purpose**, **Vehicle No**, and items, then save and print the A4 NRGP slip.

### 9.6 Reports & MIS (`Reports & MIS` Menu)
1. **Customer Stock Report**: View a unified balance of **RM Store + Production WIP + FG Store** per customer. Filter by customer and click **Print A4** or **Export**.
2. **Production Yield**: Track daily and job-card-wise **Target vs. OK vs. Rework vs. Rejected** quantities and yield percentage.
3. **Process Loss Report**: Analyze scrap and rejection quantities broken down by production stage/process.
4. **RGP Register**: Monitor all open and overdue returnable gate passes to ensure timely return of BINs, tools, and materials.

---

## 10. Printable Documents & Labels Directory

| Document / Label | Where to Print | Purpose |
| :--- | :--- | :--- |
| **Filtered Table A4 Sheet** | Any page with Filter Bar -> **Print A4** | Prints currently filtered table rows with **IntegralEMS** header & applied filters. |
| **Material Inward Receipt (GRN)** | **Material Inward** -> View -> **Print Receipt (A4)** | Official receiving receipt with barcode and IQC status. |
| **Batch Barcode Labels** | **Batch Barcodes** -> Print Label | Barcode/QR stickers for incoming reels, boxes, and batches. |
| **RM Request & Issue Letters** | **RM Requisition** -> Row Print buttons | Material request slip and store issue acknowledgement slip. |
| **MES Production Report** | **MES Station** -> Row Print icon | Stage-wise OK/Rework/Scrap history for a job card. |
| **PDI Inspection Report** | **PDI Inspection** -> Row Print icon | Final Pre-Dispatch Quality Assurance report. |
| **BIN Labels & Packing List** | **Packing Station** -> View -> Print Label / A4 List | Individual BIN stickers and complete A4 packing list. |
| **Delivery Challan & Loading Receipt** | **Delivery Challan** -> Row Print icons | Official Consignee Delivery Challan and Gate Security Loading Copy. |
| **RGP / NRGP Gate Pass** | **RGP** / **NRGP** -> Row Print icon | Gate security pass for outbound returnable/non-returnable goods. |

---

## 11. Daily Role Checklists

### Storekeeper Daily Checklist
1. Record all incoming customer challans in **Material Inward** (or bulk **Import**).
2. Hand over pending lots to Quality for **IQC Inspection**.
3. Print **Batch Barcodes** and complete **Rack Put-away** for all IQC-passed batches.
4. Process pending **RM Requisitions** in **Material Issue** and record any unused floor returns in **Material Return**.

### Quality Inspector Daily Checklist
1. Review and **Approve & Lock** pending BOMs in **BOM QC Approval**.
2. Complete **IQC Inspection** for newly arrived inwards.
3. Perform **PDI Inspection** for completed production job cards before packing.

### Production Supervisor Daily Checklist
1. Raise **RM Requisitions** for scheduled Customer POs (verifying **In Store**, **In Prod**, and substituting **Related Items** when needed).
2. Ensure operators log stage-wise **OK / Rework / Reject** counts in **MES Station**.
3. Clear pending rework items in **Rework & Rejection** before PDI.

### Dispatch Coordinator Daily Checklist
1. Pack PDI-passed PCBs into BINs at **Packing Station** and verify **FG Store** rack placement.
2. Generate **Delivery Challans** and print both **Delivery Challan** and **Loading Receipt (A4)**.
3. Track empty BIN returns in **BIN Tracking** and overdue gate passes in **RGP Register**.

