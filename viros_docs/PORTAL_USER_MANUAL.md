# IntegralEMS (iEMS) — Complete Portal User Manual

Welcome to the **IntegralEMS (iEMS)** User Manual. This step-by-step guide is written for factory staff, storekeepers, engineers, quality inspectors, production operators, and dispatch teams. It explains every screen, button, and daily operation in detail.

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

1. Open the portal URL in your browser and enter your **Username** and **Password**, then click **Login**.
2. Once signed in, the **Dashboard** opens automatically. Here you can monitor:
   - Live RM stock, pending IQC, active production jobs, and dispatch readiness.
   - Use the **Left Sidebar** to navigate between modules. Only the menus enabled for your role are shown.

![IntegralEMS Dashboard](docs/images/01_dashboard.png)

---

## 3. How to Perform Common Actions

Almost every screen in IntegralEMS follows the same clean layout and button controls. Below is how to perform each common action step by step.

### 3.1 How to Add a New Record

1. Navigate to the desired page (for example, **Masters -> Customers**).
2. Click the black primary button in the top-right corner (e.g., **+ Add Customer**, **+ New BOM**, **+ New Material Inward**).
3. A slide-over form drawer opens from the right side of the screen.
4. Fill in all required fields (marked with `*` or highlighted). Codes such as Customer Code or BOM Code are generated automatically if left blank.
5. Click **Save** at the bottom of the drawer. A confirmation toast will appear and the table will update.

![Add Customer Drawer](docs/images/08_add_customer.png)

---

### 3.2 How to View, Edit, or Delete a Single Record

On the right side of every table row, under the **Actions** column, you will see quick action icons:
- **View (Eye Icon)**: Click to open the read-only Quick View drawer showing complete details of the record. From inside the View drawer, you can also click **Edit** (or **Print** on receipt/report pages).
- **Edit (Pencil Icon)**: Opens the form drawer pre-filled with the record's data. Make your changes and click **Save** to update.
- **Delete (Trash Icon)**: Prompts for confirmation and permanently removes the record. *(If the record is already linked to live stock, BOMs, or transactions, the system protects it from accidental deletion and displays a warning.)*

![Customer Quick View Drawer](docs/images/11_view_customer.png)

---

### 3.3 How to Use Bulk Actions

On Masters pages (**Customers**, **Part Master**, **Items**, **Process Library**, **BIN Master**, **Rack Master**, **FG Rack Master**, **Tools & Jigs**), you can update, export, or delete multiple rows at once:

1. Tick the **checkbox** on the left side of each row you want to select (or tick the **top-left header checkbox** to select all visible rows).
2. As soon as at least one row is checked, the dark **Bulk Actions Bar** appears above the table:
   - **Mark Active**: Sets the status of all selected records to `Active`.
   - **Export Selected**: Downloads a CSV file containing only the checked rows.
   - **Delete Selected**: Asks for confirmation, then deletes all selected rows (records with live stock or dependencies are safely skipped).
   - **Clear**: Unchecks all selected rows and hides the bar.

![Bulk Actions Bar](docs/images/10_bulk_actions.png)

---

### 3.4 How to Import Data from CSV

Supported pages (**Customers**, **Part Master**, **Items**, **Process Library**, **BIN Master**, **Tools & Jigs**, **Customer BOM & ECN**, **Customer POs**, **Material Inward**) allow bulk uploading via CSV:

1. Click the **Import** button in the top-right action bar.
2. Inside the **Import CSV** drawer, click **Download Sample CSV Template** to get the exact column headers expected by the system.
3. Fill your data into the CSV file in Excel or a spreadsheet editor and save it as `.csv`.
4. Drag and drop the `.csv` file into the upload box (or click the box to browse and select your file).
5. Click **Upload & Import**. The status box will display how many records were **Created**, **Updated**, or **Skipped**.

![Import Customers CSV Drawer](docs/images/09_import_customers.png)

---

### 3.5 How to Filter Data, Export Filtered CSV, and Print A4

Every table page has a **Filter Bar** right above the table:
1. **Search Box**: Type any keyword (code, name, PO number, challan number) to filter rows immediately.
2. **Dropdown Filters**: Narrow results by Customer, Status, Category, Zone, or Type.
3. **Date Range (`From` / `To` / `All` / `Today`)**: On date-based pages, the filter defaults to **Today**. Click **All** to show records from all dates, or **Today** to switch back to today's records.
4. **Reset**: Clears all filters and restores the full list.
5. **Export** *(right side of Filter Bar)*: Exports **only the currently filtered rows** to a CSV file. *(The **Export CSV** button in the top bar remains available for the page's full export.)*
6. **Print A4** *(right side of Filter Bar)*: Opens a clean **A4 Print Sheet** containing **only the currently filtered rows**, complete with the **IntegralEMS** header, print timestamp, total record count, and applied filters summary.

![Customers Page Overview & Filter Bar](docs/images/02_customers.png)

---

## 4. Step-by-Step Department Operations

### Step 1: Masters Setup

Before creating BOMs or orders, configure the **Masters** menu:
1. **Customers**: Add customer profiles, GSTIN, territory, and `Inventory Locked` settings.
2. **Part Master**: Add each customer's PCB Part Numbers, revisions, and required process flags (`SMT`, `MI`, `Approval`).
3. **Items**: Add all **Components** (Resistors, Capacitors, ICs) and **Consumables** (Solder Paste, Flux, IPA) with UOM and shelf life.
4. **Process Library**: Define production stages (e.g., `SMT`, `Reflow`, `AOI`, `MI`, `Testing`).
5. **BIN Master / Rack Master / FG Rack Master**: Configure BIN codes/capacities, RM Store racks, and FG Store racks.
6. **Tools & Jigs**: Register stencils, fixtures, and jigs.

---

### Step 2: Creating BOMs (Main & Related Items) & QC Approval

1. Go to **BOM & Orders -> Customer BOM & ECN**.

![BOM List Overview](docs/images/03_bom.png)

2. Click **+ New BOM** to open the BOM creation drawer:
   - Select the **Part Number** (`BOM Code` is auto-generated, e.g., `BOM-001`).
   - Enter the **ECN Version** (default `R01`) and **ECN Reason**.
   - Under **Bill of Materials Line Items**, click **+ Add Item Row** and select each main Component/Consumable, enter `MPN / Spec`, `Designators`, `Qty/PCB`, `UOM`, and `Mount Side`.
   - Under **Related Items (Components / Consumables)**, add any alternate/substitute components or consumables that can be used if a main item is out of stock.
   - Click **Save BOM**.

![New BOM Drawer](docs/images/12_new_bom.png)

3. **Bulk Import BOMs**: Click **Import** in the top bar of **Customer BOM & ECN** to upload multiple BOMs via CSV. Download the **Sample CSV Template** inside the drawer—use `bom` in the `Item Type` column for main items and `related` for alternate items.

![Import BOMs CSV Drawer](docs/images/13_import_bom.png)

4. **QC Approval**: Go to **Quality -> BOM QC Approval**, open the pending BOM, verify the line items, and click **Approve & Lock**.
   - *Note:* Once a BOM is **QC Approved & Locked**, it cannot be edited directly. Use **BOM & Orders -> BOM ECN** to create a new revision (`R02`, `R03`, etc.).

---

### Step 3: Creating Customer Purchase Orders (POs)

1. Go to **BOM & Orders -> Customer POs**.
2. Click **+ New Customer PO** (or click **Import** to upload POs in bulk from CSV).
3. Enter **PO Number**, **Customer**, **PO Date**, **Due Date**, and **Priority**.
4. Add one or more **Part Number** rows with **BOM Code**, **Order Qty**, and **Schedule Date**, then click **Save**.

---

### Step 4: Material Inward, IQC, Batch Barcodes & Rack Put-away

1. **Material Inward (`RM Store -> Material Inward`)**:
   - Click **+ New Material Inward** when customer raw material arrives.
   - Select **Customer**, optional **PO Number**, and enter **Challan No**, **Challan Date**, **Vehicle No**, and **Transporter**.
   - Add received items with **Lot / Batch No**, **Reels**, **Challan Qty**, **Received Qty**, and **Expiry Date**, then save.
   - Use **Import** in the top bar for bulk CSV inward uploads, or click **Print Receipt (A4)** from the view drawer.

![Material Inward Overview](docs/images/04_inward.png)

2. **IQC Inspection (`Quality -> IQC Inspection`)**:
   - Open pending inwards, inspect the received quantities, and record **Passed Qty** and **Rejected Qty**.
3. **Batch Barcodes (`Quality -> Batch Barcodes`)**:
   - Generate and print barcode/QR stickers for IQC-approved batches and affix them to reels/boxes.
4. **Rack Put-away (`RM Store -> Rack Put-away`)**:
   - Assign approved batches to their RM Store rack locations.

---

### Step 5: RM Requisition & Material Issue

1. Go to **Production -> RM Requisition**.

![RM Requisition Overview](docs/images/05_rm_requisition.png)

2. Click **+ New RM Requisition**:
   - Select the **Customer PO** (or **Direct BOM**), choose the **Target Floor**, and enter **Target PCB Qty**.
   - Two preview tables appear automatically:
     - **Required Components & Store Stock Check** (Main BOM items)
     - **Related Items (Components / Consumables)** (Alternate items)
   - Review each row:
     - **Checkbox**: Uncheck a main item if **In Store** stock is insufficient, and check an alternate item in **Related Items** instead.
     - **In Store**: Live available quantity in RM Store.
     - **In Prod**: Quantity already issued to Production for that customer.
     - **Required (Editable)**: Edit the required quantity directly if you need a custom amount.
   - Click **Save Requisition**, then print the **Request Letter** if needed.

![Create RM Requisition Drawer](docs/images/14_create_requisition.png)

3. **Material Issue (`RM Store -> Material Issue`)**:
   - Store staff opens the pending requisition and issues the required batches to the production floor.
4. **Material Return & Stock (`RM Store`)**:
   - Use **Material Return** to return unused material back to store.
   - Use **Customer RM Stock** and **Stock Ledger** to view live balances and full movement history.

---

### Step 6: Production Floor, MES Station & Rework

1. **SMT Floor 1** & **MI Floor 2**: Log floor-wise production entries.
2. **MES Station (`Production -> MES Station`)**:
   - View live job cards and stage-wise progress.

![MES Station Overview](docs/images/06_mes_station.png)

   - Click **Scan Job Card** to open the MES entry drawer, select/scan the Job Card and Process Stage, enter **OK**, **Rework**, and **Reject/Scrap** quantities, and save.
   - Click the View or Print icons on any row to inspect stage logs or print the **MES Production Report**.

![MES Scan Job Card Drawer](docs/images/15_mes_scan.png)

3. **Rework & Rejection (`Production -> Rework & Rejection`)**:
   - Repair units in the rework queue and mark them as **OK** or **Scrap**.

---

### Step 7: Pre-Dispatch Inspection (PDI)

1. Go to **Quality -> PDI Inspection**.
2. Click **Scan Job Card for PDI**, select the completed job card, and record **Passed Qty**, **Rejected Qty**, and inspector details.
3. View or print the **PDI Report** from the row actions.

---

### Step 8: Packing Station, BIN Tracking & FG Store

1. **Packing Station (`Packing & FG -> Packing Station`)**:
   - Click **Scan PDI & Pack FG** to pack PDI-passed PCBs into BINs.
   - Print BIN labels or the Full A4 Packing List from the view drawer.
2. **BIN Tracking (`Packing & FG -> BIN Tracking`)**:
   - Track which BINs are `Available` or `Occupied`, and click **Scan BIN Return** when empty BINs return from the customer.
3. **FG Store (`Packing & FG -> FG Store`)**:
   - View packed FG lots and use **Move Rack** to assign or relocate BINs across FG Racks.

---

### Step 9: Dispatch (Delivery Challan, RGP & NRGP)

1. Go to **Dispatch & Gate Pass -> Delivery Challan**.

![Delivery Challan Overview](docs/images/07_delivery_challan.png)

2. Click **Create Delivery Challan**:
   - Select the **Customer** and check the packed FG lots to dispatch.
   - Enter **Invoice No**, **Vehicle No**, **Transporter**, and **Remarks**, then save.
   - Use the row action buttons to **View** or **Print Delivery Challan / Loading Receipt (A4)**.

![Create Delivery Challan Drawer](docs/images/16_create_dc.png)

3. **Returnable Gate Pass (`RGP`)**: Issue returnable items/tools/BINs and use **Receive Return** when they come back.
4. **Non-Returnable Gate Pass (`NRGP`)**: Issue and print non-returnable gate passes.

---

### Step 10: Reports & User Settings

- **Reports & MIS**:
  - **Customer Stock Report**: Consolidated RM + WIP + FG stock per customer.
  - **Production Yield**: Daily and job-wise OK vs. Rework vs. Rejection yield report.
  - **Process Loss Report**: Stage-wise scrap and loss breakdown.
  - **RGP Register**: Tracks all open and overdue returnable gate passes.
- **Settings -> Users & Roles**:
  - Administrators can create staff accounts, assign roles, and control page-level access permissions.
