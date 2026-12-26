"use client";

import React, { useMemo, useState } from 'react';
import type { PujaItemRecord, PujaPresetRecord } from '@/lib/puja-api';
import { Search, Send, CheckCircle2, X, Plus, Trash2, RotateCcw } from 'lucide-react';

type FardItem = (PujaItemRecord & { qty: number; isCustom?: false }) | { id: string; slug: string; name: string; unit: string; qty: string | number; isCustom: true };

export default function PujaFardoPage({ masterItems, presets }: { masterItems: PujaItemRecord[]; presets: PujaPresetRecord[] }) {
  const [activeTab, setActiveTab] = useState("All");
  const [searchQuery, setSearchQuery] = useState("");
  const [name, setName] = useState("");
  const [phone, setPhone] = useState("");
  const [selectedStates, setSelectedStates] = useState<Record<string, boolean | string | number>>({});
  const [customItems, setCustomItems] = useState<FardItem[]>([]);
  const [showPopup, setShowPopup] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [newItem, setNewItem] = useState({ name: '', qty: '', unit: 'piece' });
  const [submitError, setSubmitError] = useState("");
  const [whatsappLink, setWhatsappLink] = useState("");

  const displayItems = useMemo(() => {
    const allCombined = [...masterItems.map(item => ({ ...item, qty: item.quantity })), ...customItems];
    const activePreset = presets.find(preset => preset.name === activeTab);
    const presetSlugs = activePreset?.items ?? [];
    const filtered = activeTab === "All"
      ? allCombined
      : allCombined.filter(item => presetSlugs.includes(item.slug) || ("isCustom" in item && item.isCustom));

    const list = filtered.map(item => {
      const stateKey = `${activeTab}-${item.id}`;
      const isSelectedManually = selectedStates[stateKey];
      const isChecked = isSelectedManually !== undefined
        ? isSelectedManually
        : activeTab !== "All" && presetSlugs.includes(item.slug);
      const customQty = selectedStates[`${stateKey}-qty`] ?? item.qty;
      const customUnit = selectedStates[`${stateKey}-unit`] ?? item.unit;
      return { ...item, checked: !!isChecked, qty: customQty, unit: customUnit };
    });

    return list.sort((a, b) => (b.checked === a.checked ? 0 : b.checked ? 1 : -1));
  }, [activeTab, masterItems, presets, selectedStates, customItems]);

  const filteredItems = displayItems.filter(item =>
    item.name.toLowerCase().includes(searchQuery.toLowerCase())
  );

  const handleToggle = (id: number | string) => {
    const stateKey = `${activeTab}-${id}`;
    const currentStatus = displayItems.find(i => i.id === id)?.checked;
    setSelectedStates(prev => ({ ...prev, [stateKey]: !currentStatus }));
  };

  const handleUpdate = (id: number | string, field: "qty" | "unit", value: string) => {
    setSelectedStates(prev => ({ ...prev, [`${activeTab}-${id}-${field}`]: value }));
  };

  const handleAddItem = () => {
    if (!newItem.name || !newItem.qty) return;
    const newId = `user-${Date.now()}`;
      const itemToAdd = { id: newId, slug: newId, ...newItem, isCustom: true as const };
    setCustomItems(prev => [...prev, itemToAdd]);
    setSelectedStates(prev => ({ ...prev, [`${activeTab}-${newId}`]: true }));
    setNewItem({ name: '', qty: '', unit: 'piece' });
    setShowPopup(false);
  };

  const handleDeleteItem = (id: number | string) => {
    if(confirm("Are you sure?")) {
      setCustomItems(prev => prev.filter(item => item.id !== id));
    }
  };

  // রিসেট বাটন ফাংশন
  const handleReset = () => {
    if(confirm("Reset everything? Your custom items and selections will be cleared.")) {
      setSelectedStates({});
      setCustomItems([]);
      setName("");
      setPhone("");
      setSubmitError("");
      setWhatsappLink("");
    }
  };

  const handleSubmit = async () => {
    setSubmitError("");
    if (!name.trim()) return setSubmitError("Please enter your name.");
    if (!phone.trim()) return setSubmitError("Please enter your phone number.");
    const selected = displayItems.filter(item => item.checked);
    if (selected.length === 0) return setSubmitError("Select at least one puja item.");
    const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "");
    if (!baseUrl) return setSubmitError("Booking service is not configured yet.");
    setIsSubmitting(true);
    try {
      const response = await fetch(`${baseUrl}/bookings`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          name: name.trim(),
          phone: phone.trim(),
          items: selected.map(item => ({
            id: typeof item.id === "number" ? item.id : null,
            name: item.name,
            quantity: Number(item.qty),
            unit: item.unit,
          })),
        }),
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || "Could not save the booking.");
      const message = [
        `Puja Fardo (${activeTab})`,
        ...selected.map((item, index) => `${index + 1}. ${item.name}: ${item.qty} ${item.unit}`),
        `Name: ${name.trim()}`,
        `Phone: ${phone.trim()}`,
        `Booking: #${result.booking.id}`,
      ].join("\n");
      const destination = phone.replace(/[^0-9]/g, "");
      const normalizedPhone = destination.startsWith("91") ? destination : `91${destination}`;
      setWhatsappLink(`https://wa.me/${normalizedPhone}?text=${encodeURIComponent(message)}`);
    } catch (error) {
      setSubmitError(error instanceof Error ? error.message : "Could not save the booking.");
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-gray-100 py-6 px-2 flex flex-col items-center relative">
      <div className="w-full max-w-md bg-white shadow-2xl rounded-3xl overflow-hidden border relative z-10">

        {/* Header */}
        <div className="p-5 bg-orange-600 text-white">
          <div className="flex justify-between items-center mb-4">
            <h1 className="text-xl font-black tracking-tighter">RUDRAANJALI STORE</h1>
            <button onClick={handleReset} className="flex items-center gap-1 text-[10px] bg-orange-700/50 hover:bg-red-600 border border-orange-400 px-2 py-1 rounded-lg transition-all font-bold">
              <RotateCcw className="w-3 h-3" /> RESET ALL
            </button>
          </div>
          <div className="relative">
            <input type="text" placeholder="Search puja items..." className="w-full p-2.5 pl-10 rounded-xl text-gray-900 text-sm outline-none" value={searchQuery} onChange={(e) => setSearchQuery(e.target.value)} />
            <Search className="absolute left-3 top-2.5 text-gray-400 w-4 h-4" />
          </div>
        </div>

        {/* Tabs */}
        <div className="flex bg-orange-50 p-2 overflow-x-auto gap-1.5 border-b no-scrollbar">
          {["All", ...presets.map(preset => preset.name)].map(tab => (
            <button key={tab} onClick={() => setActiveTab(tab)}
              className={`px-4 py-1.5 rounded-lg text-[11px] font-black transition-all whitespace-nowrap ${
                activeTab === tab ? 'bg-orange-600 text-white shadow-md' : 'text-orange-800 hover:bg-orange-100'
              }`}
            >
              {tab}
            </button>
          ))}
        </div>

        {/* List Section */}
        <div className="p-3 space-y-2 overflow-y-auto bg-gray-50" style={{ height: '400px' }}>
          {filteredItems.length === 0 && <p className="rounded-xl bg-white p-4 text-center text-sm text-gray-600">Puja items will appear here when the store catalog is connected.</p>}
          {filteredItems.map(item => (
            <div key={item.id} className={`p-3 rounded-xl border transition-all ${item.checked ? 'border-orange-300 bg-orange-50 shadow-sm' : 'border-gray-200 bg-white'}`}>
              <div className="flex justify-between items-center">
                <div className="flex items-center gap-3 flex-1" onClick={() => handleToggle(item.id)}>
                  <div className={`w-5 h-5 rounded border-2 flex items-center justify-center ${item.checked ? 'bg-orange-600 border-orange-600' : 'border-gray-300'}`}>
                    {item.checked && <CheckCircle2 className="text-white w-3.5 h-3.5" />}
                  </div>
                  <div className="flex flex-col">
                    <span className={`text-sm font-bold ${item.checked ? 'text-orange-900' : 'text-gray-600'}`}>{item.name}</span>
                    {"isCustom" in item && item.isCustom && <span className="text-[8px] text-orange-400 font-bold uppercase mt-0.5 italic">Added by you</span>}
                  </div>
                </div>

                <div className="flex items-center gap-1.5">
                  {item.checked && (
                    <div className="flex items-center gap-1 bg-white p-1 rounded-md border border-orange-100">
                      <input type="number" value={String(item.qty)} onChange={(e) => handleUpdate(item.id, 'qty', e.target.value)} className="w-10 p-0.5 text-[11px] text-center font-bold text-orange-900 outline-none" />
                      <select value={String(item.unit)} onChange={(e) => handleUpdate(item.id, 'unit', e.target.value)} className="text-[10px] font-bold text-orange-700 bg-transparent outline-none">
                        <option value="piece">Pc</option><option value="gram">Gm</option><option value="kg">KG</option><option value="packet">Pkt</option>
                      </select>
                    </div>
                  )}
                  {"isCustom" in item && item.isCustom && (
                    <button onClick={(e) => { e.stopPropagation(); handleDeleteItem(item.id); }} className="p-1.5 text-red-400 hover:text-red-600 rounded-lg" aria-label={`Remove ${item.name}`}><Trash2 className="w-4 h-4" /></button>
                  )}
                </div>
              </div>
            </div>
          ))}

          <button onClick={() => setShowPopup(true)} className="w-full mt-4 py-3 border-2 border-dashed border-orange-200 rounded-2xl text-orange-500 font-bold flex items-center justify-center gap-2 hover:bg-orange-50 transition-all">
            <Plus className="w-5 h-5" /> Add Extra Item
          </button>
        </div>

        {/* Footer */}
        <div className="p-5 bg-white border-t">
          <input type="text" autoComplete="name" placeholder="Customer Name" className="w-full p-3 border rounded-xl mb-3 outline-none text-sm bg-gray-50 font-bold" value={name} onChange={(e) => setName(e.target.value)} />
          <input type="tel" autoComplete="tel" placeholder="Customer Mobile Number" className="w-full p-3 border rounded-xl mb-3 outline-none text-sm bg-gray-50 font-bold" value={phone} onChange={(e) => setPhone(e.target.value)} />
          {submitError && <p role="alert" className="mb-3 text-sm text-red-700">{submitError}</p>}
          {whatsappLink ? (
            <a href={whatsappLink} target="_blank" rel="noopener noreferrer" className="w-full bg-green-600 text-white font-black py-4 rounded-xl flex items-center justify-center gap-2 shadow-lg text-xs tracking-widest uppercase">
              <CheckCircle2 className="w-4 h-4" /> Booking saved · open WhatsApp
            </a>
          ) : (
            <button onClick={handleSubmit} disabled={isSubmitting} className="w-full bg-green-600 text-white font-black py-4 rounded-xl flex items-center justify-center gap-2 shadow-lg active:scale-95 transition-all text-xs tracking-widest uppercase disabled:opacity-60">
              <Send className="w-4 h-4" /> {isSubmitting ? "SAVING BOOKING…" : "SAVE & CONTINUE TO WHATSAPP"}
            </button>
          )}
        </div>
      </div>

      {/* PopUp Modal */}
      {showPopup && (
        <div className="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
          <div className="bg-white w-full max-w-xs rounded-3xl p-6 shadow-2xl border border-orange-100 scale-in-center animate-in zoom-in duration-200">
            <div className="flex justify-between items-center mb-6">
              <h2 className="text-lg font-black text-orange-600 uppercase italic">Add Item</h2>
              <button onClick={() => setShowPopup(false)} className="p-1 bg-gray-100 rounded-full text-gray-400"><X className="w-4 h-4" /></button>
            </div>
            <div className="space-y-4">
              <input autoFocus type="text" placeholder="Item Name" className="w-full p-3 border rounded-xl outline-none focus:border-orange-500 bg-gray-50 text-sm font-bold shadow-inner" value={newItem.name} onChange={(e) => setNewItem({...newItem, name: e.target.value})} />
              <div className="flex gap-2">
                <input type="number" placeholder="Qty" className="flex-1 p-3 border rounded-xl outline-none focus:border-orange-500 bg-gray-50 text-sm font-bold shadow-inner" value={newItem.qty} onChange={(e) => setNewItem({...newItem, qty: e.target.value})} />
                <select className="w-24 p-3 border rounded-xl outline-none bg-orange-50 text-xs font-black text-orange-700 shadow-inner" value={newItem.unit} onChange={(e) => setNewItem({...newItem, unit: e.target.value})}>
                  <option value="piece">Piece</option><option value="gram">Gram</option><option value="kg">KG</option><option value="packet">Pkt</option>
                </select>
              </div>
              <button onClick={handleAddItem} className="w-full bg-orange-600 text-white font-black py-4 rounded-xl mt-2 shadow-lg active:scale-95 transition-all">SAVE TO LIST</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
