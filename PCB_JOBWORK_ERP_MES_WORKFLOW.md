# PCB Manufacturing Job Work ERP + MES Integration
## Complete Operational Workflow & Step-by-Step Development Roadmap

---

## 1. Executive Workflow Architecture

This system is specifically engineered for **PCB Job Work Assembly & Manufacturing** (SMT Line + Manual Insertion MI + Quality + Packing + Dispatch + MES Integration). 

### 1.1 High-Level Manufacturing & Transaction Lifecycle

```mermaid
flowchart TD
    subgraph S1["1. Engineering & Masters"]
        CUST["Customer Master<br/>(Inventory Locked)"] --> PART["Part Master & Motherboard<br/>(2-20 Process Mapping)"]
        PART --> CONS["Consumables Mapping<br/>(Paste, Bar, Flux, etc.)"]
        PART --> BOM["Customer BOM & ECN<br/>(QC Controlled)"]
    end

    subgraph S2["2. Customer Order & Inward"]
        CPO["Customer PO(s)"] --> INW["Material Inward<br/>(Customer Excel Import)"]
        INW --> GRN["GRN Generation"]
        GRN --> IQC{"IQC Inspection"}
        IQC -->|Reject| CREJ["Component Rejection"]
        IQC -->|Pass / Hold| BCD["Batch Barcode Printing<br/>(Zebra / CipherLab)"]
        BCD --> RMSTORE["RM Store Put-away<br/>(Bin Location & FIFO)"]
    end

    subgraph S3["3. Production Request & Material Issuance"]
        RMSTORE --> REQ["RM Request<br/>(Auto Consumables Calc)"]
        REQ --> ISS["Bundle Issuance<br/>(e.g., 950 needed, 1000 issued)"]
        ISS --> SLA{"Operator Acceptance<br/>(Within Time Limit)"}
        SLA -->|Delayed| JUST["Justification Required"]
    end

    subgraph S4["4. SMT Production (Floor 1)"]
        SLA --> SMT["SMT Line Process<br/>(Top & Bottom Tracking)"]
        SMT --> AOI["Post AOI Inspection"]
        AOI --> SFG1["SFG1 Generated"]
    end

    subgraph S5["5. MI Production & MES (Floor 2)"]
        SFG1 --> MIREC["MI Floor Material Receipt"]
        MIREC --> MES["MES Scanning Sequence<br/>(2 to 20 Configured Steps)"]
        MES -->|NG| RWK["Rework / Scrap Decision"]
        MES -->|OK Output| SFG2["MI-SFG2 Generated"]
    end

    subgraph S6["6. Packing & PDI"]
        SFG2 --> BIN["Packing in BIN<br/>(Own QR / Customer BIN / Carton)"]
        BIN --> PDI{"PDI Inspection (QC)"}
        PDI -->|Pass| FG["FG Store<br/>(Location & Dispatch Reserve)"]
    end

    subgraph S7["7. Dispatch & Gate Pass"]
        FG --> DC["Delivery Challan (DC)"]
        FG --> RGP["RGP (Returnable with Overdue Alerts)"]
        FG --> NRGP["NRGP (Non-Returnable)"]
    end

    S1 --> S2 --> S3 --> S4 --> S5 --> S6 --> S7
```

---

## 2. Core Architectural Pillars

### 2.1 Customer-Wise Isolation & Inventory Locking
> [!IMPORTANT]
> **Strict Isolation Rule**: Material inwarded for Customer A is locked to Customer A. The system strictly blocks issuing Customer A's inventory to Customer B's production orders unless an authorized multi-level managerial override is approved.

### 2.2 Ledger-Based Inventory Movement (Never Direct Quantity Edits)
Every movement in raw material, SFG, or FG must generate an immutable ledger transaction:
- `INWARD` $\rightarrow$ `GRN` $\rightarrow$ `IQC_PASS` $\rightarrow$ `PUTAWAY` $\rightarrow$ `RM_ISSUE` $\rightarrow$ `SMT_CONSUMPTION` $\rightarrow$ `RETURN_MRN` $\rightarrow$ `PROCESS_LOSS` $\rightarrow$ `SFG_TRANSFER` $\rightarrow$ `PACKING` $\rightarrow$ `FG_TRANSFER` $\rightarrow$ `DISPATCH_DC`

### 2.3 MES Integration Layer (Dual Database Architecture)
- **ERP Application Core**: Web portal + Android Mobile Scanner (PHP / Node / MySQL / MSSQL).
- **MES Output Tables**: Dedicated table schema in SQL Server (`mes_scan_events`, `mes_process_logs`) with real-time sequence validation.
- If an operator scans a stage out of order (e.g. attempting Cleaning before Visual Inspection), the scanner immediately raises a blocking pop-up error.

---

## 3. Operational Workflow (Stage-by-Stage Specification)

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    actor S as Store / Inward
    actor QC as QC Manager
    actor OP as SMT/MI Operator
    participant ERP as ERP System
    participant MES as MES Layer (SQL Server)
    actor D as Dispatch

    C->>ERP: Submits BOM & Purchase Orders (POs)
    QC->>ERP: Verifies & Locks BOM (ECN controlled)
    C->>S: Delivers Material + Delivery Excel File
    S->>ERP: Imports Material via Excel & Generates GRN
    QC->>ERP: Performs IQC (Pass/Fail/Hold/Rejection)
    S->>ERP: Generates Batch Barcodes & Put-away to Bin Location (FIFO)
    OP->>ERP: Generates RM Requisition (Auto Consumables mapped)
    S->>ERP: Issues Material (Bundle Excess & Balance tracked)
    OP->>ERP: Accepts Material within SLA & Starts SMT Line
    ERP->>ERP: SMT Top/Bottom Tracking on Single Serial -> AOI -> SFG1
    OP->>MES: Scans PCB Serial through MI Floor Processes (Steps 1 to N)
    MES-->>ERP: Validates sequence, logs OK/NG, outputs to SQL Server
    OP->>ERP: Packs in Own BIN (QR Scanned) / Customer BIN
    QC->>ERP: Conducts PDI Inspection -> Moves to FG Store
    D->>ERP: Generates DC / RGP / NRGP with Vehicle & Tracking details
```

### Stage 1: Masters & Engineering Setup
1. **Customer Master** *(Completed)*: KYC, GSTIN, currency, territory, status.
2. **Part Master & Motherboard**:
   - Customer selection, Customer Part No., Part Name, Motherboard Name.
   - Process count (2 to 20 configurable processes).
   - SMT required (Yes/No), MI required (Yes/No).
   - Pack Size & Default BIN Type.
   - **Consumables Mapping**: Automatically link required chemicals/flux/paste (e.g., Solder Paste 0.2 kg, Solder Bar 0.5 kg, Liquid Flux 0.1 Ltr, Cleaning Solvent).
   - Excel Import for Bulk Part Upload.
3. **BOM & ECN Management**:
   - Multiple customer POs can map to a single BOM.
   - Only QC-authorized users can modify BOMs.
   - Any quantity change ($\pm$) requires approval and generates a new ECN version.
4. **Tools, Jigs & Fixtures Master**:
   - Stencil, wave solder pallets, testing jigs mapped to specific customer parts.

### Stage 2: Purchase Order & Material Inward
1. **Customer PO**: Register POs against approved BOM with line-item quantities and scheduled dates.
2. **Material Inward Excel Import**: Upload customer shipment manifest directly (e.g., 2,000 components in 10 reels of 200 each).
3. **GRN (Goods Receipt Note)**: Instant GRN generation upon arrival.
4. **IQC Inspection**:
   - Check component specs, solderability, visual defects.
   - Decision: **Pass**, **Fail**, **Hold**, or **Component Rejection**.
5. **Batch Barcode Printing & Location Allocation**:
   - Generate unique 1D/2D barcodes per batch.
   - Mobile scanner scans Bin Location barcode and Batch barcode to store with FIFO stamp.

### Stage 3: RM Requisition & Material Issuance
1. **Production Request**: Operator selects Customer $\rightarrow$ Part No. $\rightarrow$ Target Quantity.
2. **Auto-Consumable Calculation**: System reads Part Consumable mapping and computes chemical/solder paste requirements automatically. Non-BOM manual consumables can also be added.
3. **Bundle Issuance**:
   - Required: 950 Nos., Issued: 1,000 Nos. (Full sealed reel).
   - Balance (50 Nos.) tracked as on-floor stock, scrap, or return.
4. **SLA Acceptance**: Floor operator must scan and accept issued batch within configured SLA minutes (e.g., 30 mins) or submit a justification reason.

### Stage 4: SMT Floor 1 (Surface Mount)
1. Single continuous automated production flow for surface mount components.
2. **Top & Bottom Tracking**: Both sides tracked against the identical PCB serial number.
3. **Post-AOI (Automated Optical Inspection)**: Visual solder and polarity verification.
4. **SFG1 Generation**: Validated boards become Semi-Finished Goods 1 (SFG1) and move to Floor 2.

### Stage 5: MI Floor 2 (Manual Insertion) & MES Integration
1. Receive SFG1 from Floor 1 with batch verification.
2. Execute **2 to 20 mapped sequential processes**:
   - *Example*: Component Insertion $\rightarrow$ Wave Soldering $\rightarrow$ Visual Inspection $\rightarrow$ Ultrasonic Cleaning $\rightarrow$ ICT / Functional Testing $\rightarrow$ Final Mechanical Assembly.
3. **MES Scanning Validation**:
   - Scanner displays current PCB serial number, completed processes, and next required stage.
   - Out-of-sequence scan or skipped step triggers a hard-stop audio-visual warning.
   - NG items routed to Rework loop.
   - Output transactions synced with SQL Server database table.
4. Completion generates **MI-SFG2**.

### Stage 6: Rework, Rejection & Process Loss Management
1. **Universal Rejection Capture**: Available at Receiving, IQC, SMT, Post-AOI, MI, Rework, PDI, and Packing.
2. **Input vs Output Loss**:
   $$\text{Process Loss} = \text{Input Qty} - (\text{OK Output} + \text{Rework} + \text{Scrap Rejection})$$
3. Process loss exceeding threshold requires Production Manager sign-off.
4. **Material Return (MRN)**: Unused components return to RM Store with X-Ray inspection verification for reel quantity counting.

### Stage 7: Packing, BIN Management & PDI
1. **BIN Selection**:
   - **Own BIN**: QR code scanned from physical bin, pack size validated.
   - **Customer BIN**: Customer-provided code tracked.
   - **Carton**: Corrugated box packaging with label printing.
2. **Separate BIN Tracking Screen**: Live status of all bins (Available, Occupied, In-Transit, Customer Premises, Returnable Aging).
3. **PDI (Pre-Delivery Inspection)**: AQL-based final quality audit.
4. Approved goods moved into **FG Store** with assigned rack/location.

### Stage 8: Dispatch, DC, RGP & NRGP
1. **Delivery Challan (DC)**: Linked to Customer PO, Part, Batch, Bin numbers, Vehicle No., and E-Way bill.
2. **RGP (Returnable Gate Pass)**: For customer bins, stencils, testing fixtures sent out. Includes expected return date, overdue triggers, and automatic email/SMS escalation alerts.
3. **NRGP (Non-Returnable Gate Pass)**: For samples, scrapped components, or consumable discards.

---

## 4. Step-by-Step Development Roadmap

```mermaid
gantt
    title PCB Manufacturing Job Work ERP + MES Roadmap
    dateFormat  YYYY-MM-DD
    section Phase 1: Foundation & Masters
    Customer Master (Complete)       :done, p1_1, 2026-11-24, 2026-11-25
    Part Master & Consumable Mapping :active, p1_2, 2026-11-26, 4d
    BOM & ECN Approval Flow          :p1_3, after p1_2, 3d
    Customer PO Management           :p1_4, after p1_3, 3d
    section Phase 2: Inventory & Store
    Customer Inward Excel Import     :p2_1, after p1_4, 3d
    GRN & IQC Inspection Module      :p2_2, after p2_1, 4d
    Batch Barcode & FIFO Location    :p2_3, after p2_2, 3d
    RM Requisition & Bundle Issuance :p2_4, after p2_3, 4d
    section Phase 3: Production & MES
    SMT Floor 1 & AOI (SFG1)         :p3_1, after p2_4, 4d
    MI Floor 2 (2-20 Process Flow)   :p3_2, after p3_1, 5d
    MES Scan Validation & SQL Layer  :p3_3, after p3_2, 4d
    section Phase 4: Quality & Packing
    Rework, Rejection & Process Loss :p4_1, after p3_3, 4d
    BIN Master (Own QR / Customer)   :p4_2, after p4_1, 3d
    PDI & FG Store Put-away          :p4_3, after p4_2, 3d
    section Phase 5: Dispatch & Gate Pass
    Delivery Challan (DC)            :p5_1, after p4_3, 3d
    RGP & NRGP with Alerts           :p5_2, after p5_1, 3d
    Tools, Jigs & Fixtures Tracking  :p5_3, after p5_2, 3d
    section Phase 6: Reporting & Hardware
    Executive MIS & Analytics        :p6_1, after p5_3, 4d
    Zebra & CipherLab Scanner Tests  :p6_2, after p6_1, 3d
```

### Phase Breakdown & Deliverables

| Phase | Module Focus | Core Tables | Key Deliverables & UI Pages |
| :--- | :--- | :--- | :--- |
| **Phase 1** *(In Progress)* | **Foundation & Engineering Masters** | `ve_customers`, `ve_parts`, `ve_part_processes`, `ve_part_consumables`, `ve_boms`, `ve_bom_items`, `ve_bom_ecn`, `ve_customer_pos` | 1. Part Master UI with Excel Import<br/>2. Process Stage Mapping (2-20 Steps)<br/>3. Consumables Formula Builder<br/>4. BOM Builder with QC Approval & ECN Versioning<br/>5. Customer PO Registration |
| **Phase 2** | **Material Inward & RM Store** | `ve_inward_manifests`, `ve_grn`, `ve_iqc_inspections`, `ve_stock_batches`, `ve_stock_locations`, `ve_stock_ledger` | 1. Customer Excel Inward Importer<br/>2. GRN Generation & IQC Pass/Fail/Hold<br/>3. Batch Barcode Label Generator (Zebra ZD421)<br/>4. Location Allocation & FIFO Rule Enforcement<br/>5. RM Requisition with Auto-calculated Consumables |
| **Phase 3** | **Production & MES Integration** | `ve_production_orders`, `ve_smt_tracking`, `ve_mi_orders`, `ve_mes_scan_events`, `ve_mes_sync_log` | 1. SMT Floor 1 Start/Stop & Top-Bottom Tracking<br/>2. Post-AOI Inspection & SFG1 Creation<br/>3. MI Floor 2 Process Sequence Enforcer<br/>4. SQL Server MES Scan Events Table Integration<br/>5. Mobile/PDA Out-of-Sequence Blocking Alert |
| **Phase 4** | **Rejection, BIN & FG Store** | `ve_rejections`, `ve_rework_logs`, `ve_process_loss`, `ve_bins`, `ve_bin_movements`, `ve_pdi_inspections`, `ve_fg_store` | 1. Stage-wise Rejection Entry (IQC/SMT/MI/PDI)<br/>2. Process Loss Approval Matrix<br/>3. Own BIN QR Code Printing & Tracking<br/>4. Dedicated BIN Tracking Dashboard<br/>5. PDI Inspection & FG Store Location Placement |
| **Phase 5** | **Dispatch & Gate Pass** | `ve_delivery_challans`, `ve_dc_items`, `ve_rgp`, `ve_nrgp`, `ve_tools_jigs` | 1. Delivery Challan (DC) Generator<br/>2. RGP Register with Due Date & Overdue Notifications<br/>3. NRGP Generator<br/>4. Tools, Jigs & Stencil Lifecycle Management |
| **Phase 6** | **MIS Reports & Hardware Deployment** | Audit views, Aggregated KPI views | 1. Customer-wise Stock Ledger & Aging<br/>2. FIFO Violation & Material Loss Reports<br/>3. Operator Efficiency & Yield Dashboard<br/>4. CipherLab RS10 / PDA Hardware Testing |

---

## 5. Immediate Next Step: Phase 1 Implementation Plan

With the **Customer Master** (`customers.php` and `[dbo].[ve_customers]`) already built and running live:

1. **Next Module to Build**: **Part Master & Consumable Mapping (`parts.php`)**
   - Fields: Customer selection, Part No., Part Name, Motherboard Name, Process Count (2 to 20), SMT Required, MI Required, Packing Type, Pack Size.
   - Nested sub-grid: Consumables requirement table (e.g. Solder Paste in Kg, Solder Bar in Kg, Flux in Ltr).
   - Excel Import facility for uploading 50+ customer parts in bulk.
2. **Follow-up Module**: **BOM & ECN Management (`bom.php`)**
   - Upload Customer BOM line items.
   - QC Authorization check for edits and revision history log.

---
*Document Version: 1.0.0 — iEMS PCB Job Work ERP + MES Integration Architecture*
