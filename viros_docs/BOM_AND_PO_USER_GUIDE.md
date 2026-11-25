# Customer BOM & ECN + Customer POs — User Guide (iEMS)

यह डॉक्यूमेंट बताता है कि **Phase 1: BOM & Orders** के दोनों मॉड्यूल — **Customer BOM & ECN** और **Customer POs** — को कैसे इस्तेमाल करना है और इनका आपस में क्या संबंध है।

---

## 1. मॉड्यूल तक कैसे पहुँचें? (Navigation)

साइडबार में **BOM & Orders** सेक्शन के अंदर दोनों पेज उपलब्ध हैं:

| मॉड्यूल | साइडबार पथ | फ़ाइल | मुख्य उद्देश्य |
| :--- | :--- | :--- | :--- |
| **Customer BOM & ECN** | `BOM & Orders` → `Customer BOM & ECN` | `bom.php` | Part का Bill of Materials बनाना, QC Approval लॉक लगाना और ECN Revision मैनेज करना |
| **Customer POs** | `BOM & Orders` → `Customer POs` | `customer_pos.php` | Customer Purchase Order दर्ज करना, Part व Approved BOM लिंक करना और ऑर्डर प्रोग्रेस ट्रैक करना |

---

## 2. डेटा की निर्भरता (Prerequisite Order)

इन दोनों पेजों में एंट्री करने से पहले ये मास्टर डेटा तैयार होना चाहिए:
1. **Customers** (`customers.php`) — सक्रिय (`active`) कस्टमर।
2. **Consumables** (`consumables.php`) — **Component** (Resistors, Capacitors, ICs आदि) और **Consumable** (Solder Paste, Flux आदि)।
3. **Part Master** (`parts.php`) — कस्टमर का PCB Part Number।

---

## 3. Customer BOM & ECN (`bom.php`) कैसे इस्तेमाल करें?

### Step 1: नया BOM बनाएँ
1. ऊपर दाईं ओर **+ New BOM** बटन पर क्लिक करें।
2. **BOM & ECN Header Details** भरें:
   - **BOM Code**: ऑटो-जनरेट (`BOM-001`) होता है, या आप अपना कस्टम कोड भी लिख सकते हैं।
   - **ECN Revision**: डिफ़ॉल्ट `R01` रहता है।
   - **Part Number** *(अनिवार्य)*: Searchable ड्रॉपडाउन से Part चुनें।
   - **ECN Change Reason / Reference**: जैसे `Initial Production Release R01`।
3. **Bill of Materials Line Items** जोड़ें (दो तरीके हैं):
   - **मैन्युअल तरीका**: **+ Add Item Row** दबाएँ, **Component / Consumable** चुनें (UOM और Category अपने आप भर जाएंगे), फिर **MPN / Spec**, **Designators** (जैसे `R1, R2, R5`), **Qty/PCB**, और **Mount Side** (`TOP`, `BOTTOM`, `BOTH`, `MI / THT`) भरें।
   - **CSV बल्क इम्पोर्ट**: **Sample CSV** डाउनलोड करके उसमें लाइन-आइटम्स भरें और **Import CSV** से अपलोड करें — सारी पंक्तियाँ (rows) सीधे फॉर्म टेबल में लोड हो जाएँगी।
4. **Save BOM** पर क्लिक करें।
   - सेव होने पर स्टेटस **Pending QC** और लॉक स्टेट **Editable** रहता है।

### Step 2: QC Approval और BOM Lock करना
1. टेबल में किसी **Pending QC** BOM की रो पर **Quick View (आँख वाला आइकन)** दबाएँ।
2. सभी लाइन-आइटम्स चेक करें और ऊपर एक्शन स्ट्रिप में **✓ QC Approve & Lock** बटन दबाएँ।
   - **असर**:
     - BOM का स्टेटस **QC Approved** और लॉक स्टेट **Locked** हो जाता है।
     - लॉक होने के बाद इस BOM को कोई एडिट या डिलीट नहीं कर सकता।
     - `Part Master` में उस Part का `bom_version` अपने आप इस ECN Revision (`R01`) से अपडेट हो जाता है।
   - यदि कोई गलती हो तो **✕ QC Reject** दबाकर कारण लिखें; इससे BOM अनलॉक रहेगा और इंजीनियर उसे सुधार पाएगा।

### Step 3: लॉक किए गए BOM में बदलाव करना (New ECN Revision)
1. लॉक हो चुके BOM का **Quick View** खोलें।
2. **+ New ECN Revision** बटन पर क्लिक करें और बदलाव का कारण (ECN Reason) लिखें।
3. सिस्टम पुराने BOM की सारी सामग्री कॉपी करके नया Revision (`BOM-001-R02` / `R02`) बना देगा, पुराना Revision `inactive` हो जाएगा, और नया Revision **Pending QC (Editable)** खुल जाएगा।
4. Quick View के सबसे नीचे **ECN Audit & Revision History** में हर Create, Update, QC Approve/Reject, और New ECN का पूरा रिकॉर्ड दिखता है।

---

## 4. Customer POs (`customer_pos.php`) कैसे इस्तेमाल करें?

### Step 1: नया Customer PO दर्ज करें
1. ऊपर दाईं ओर **+ New Customer PO** बटन पर क्लिक करें।
2. **Purchase Order Header** भरें:
   - **Customer PO Number** *(अनिवार्य)*: कस्टमर का असली PO नंबर (जैसे `PO/2026/0045`) या ऑटो `CPO-001`।
   - **Customer** *(अनिवार्य)*: Searchable ड्रॉपडाउन से कस्टमर चुनें।
   - **PO Date** और **Delivery Due Date** चुनें।
   - **Priority**: `Normal`, `Urgent`, या `Critical`।
   - **PO Status**: `Open`, `In Progress`, `On Hold`, `Completed`, या `Cancelled`।

### Step 2: Part और Approved BOM लिंक करें
1. **Order Line Items** में **+ Add Part Line** दबाएँ।
2. **Part Number** चुनें।
   - जैसे ही आप Part चुनते हैं, उसका **QC Approved BOM** (`Linked BOM / ECN`) अपने आप सिलेक्ट हो जाता है (ज़रूरत हो तो आप दूसरा BOM भी चुन सकते हैं)।
3. **Order Qty** (PCBs की संख्या), **Schedule Date**, और **Remarks** भरें।
4. **Save Customer PO** पर क्लिक करें।

### Step 3: PO ट्रैक, एडिट और एक्सपोर्ट करना
- **फ़िल्टर व सर्च**: ऊपर सर्च बार, Customer फ़िल्टर, और Status फ़िल्टर से किसी भी PO को तुरंत खोजें।
- **Quick View**: आँख वाले आइकन से PO की पूरी जानकारी और हर Part का **Ordered / Produced / Dispatched** ब्रेकअप देखें।
- **सुरक्षा नियम**: यदि किसी PO पर Production या Dispatch की मात्रा दर्ज हो चुकी है, तो सिस्टम उस PO को डिलीट नहीं करने देगा।
- **Export CSV**: ऊपर **Export CSV** बटन से फ़िल्टर किए हुए PO रिकॉर्ड्स की एक्सेल/CSV रिपोर्ट डाउनलोड करें।
