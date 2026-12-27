document.addEventListener("DOMContentLoaded", () => {
  document.addEventListener("submit", (event) => {
    const form = event.target.closest("form[data-confirm-delete]")
    if (!form) return
    if (!window.confirm(form.dataset.confirmMessage || "Delete this item? This action cannot be undone.")) {
      event.preventDefault()
    }
  })

  const updateGalleryPreview = (picker) => {
    const preview = picker.closest(".gallery-field")?.querySelector("[data-gallery-preview]")
    if (!preview) return
    preview.replaceChildren()
    Array.from(picker.selectedOptions).forEach((option) => {
      const image = document.createElement("img")
      image.src = option.value
      image.alt = option.textContent || ""
      image.loading = "lazy"
      preview.append(image)
    })
  }

  const updateHomepageMediaPreview = (slide) => {
    const source = slide.querySelector("[data-media-url]")?.value.trim() || ""
    const type = slide.querySelector("[data-media-type-select]")?.value || "image"
    const image = slide.querySelector("[data-media-preview] img")
    const video = slide.querySelector("[data-media-preview] video")
    if (image) {
      image.hidden = type !== "image" || !source
      if (type === "image" && source) image.src = source
    }
    if (video) {
      video.hidden = type !== "video" || !source
      if (type === "video" && source) video.src = source
      else video.removeAttribute("src")
    }
  }

  const updateTemplateFields = (root = document) => {
    const fields = root.matches?.("[data-template-field]")
      ? [root]
      : Array.from(root.querySelectorAll("[data-template-field]"))
    fields.forEach((field) => {
      const type = field.querySelector("[data-template-type]")?.value || "text"
      field.querySelectorAll("[data-field-types]").forEach((control) => {
        control.hidden = control.dataset.fieldTypes !== type
      })
      const repeater = field.querySelector("[data-repeater-settings]")
      if (repeater) repeater.hidden = type !== "repeater"
      field.querySelectorAll("[data-subfield-row]").forEach((row) => {
        const subfieldType = row.querySelector("[data-subfield-type]")?.value || "text"
        const options = row.querySelector("[data-subfield-options]")
        if (options) options.hidden = subfieldType !== "select"
      })
    })
  }

  let menuItemSequence = 0
  const refreshMenuParents = (form) => {
    const rows = Array.from(form.querySelectorAll("[data-menu-item]"))
    const parentByKey = new Map(rows.map((row) => [
      row.dataset.menuKey,
      row.querySelector("[data-menu-parent]")?.value || "",
    ]))
    const keys = new Set(rows.map((row) => row.dataset.menuKey))
    rows.forEach((row) => {
      const key = row.dataset.menuKey
      const parent = parentByKey.get(key)
      if (parent && (!keys.has(parent) || parent === key)) {
        row.querySelector("[data-menu-parent]").value = ""
        parentByKey.set(key, "")
      }
    })
    const rootRows = rows.filter((row) => !parentByKey.get(row.dataset.menuKey))

    rows.forEach((row) => {
      const selector = row.querySelector("[data-menu-parent]")
      if (!selector) return
      const selectedParent = parentByKey.get(row.dataset.menuKey) || ""
      const hasChildren = rows.some((candidate) => parentByKey.get(candidate.dataset.menuKey) === row.dataset.menuKey)
      selector.replaceChildren(new Option("Top level", ""))
      rootRows.filter((candidate) => candidate !== row).forEach((candidate) => {
        const option = new Option(
          candidate.querySelector("[data-menu-label]")?.value.trim() || "Untitled menu item",
          candidate.dataset.menuKey,
        )
        selector.add(option)
      })
      selector.value = Array.from(selector.options).some((option) => option.value === selectedParent)
        ? selectedParent
        : ""
      selector.disabled = hasChildren
      row.classList.toggle("menu-subitem", Boolean(selector.value))
    })
  }

  document.querySelectorAll("[data-gallery-picker]").forEach(updateGalleryPreview)
  updateTemplateFields()

  document.querySelectorAll("[data-menu-builder]").forEach((form) => {
    refreshMenuParents(form)
    form.addEventListener("submit", () => {
      const items = Array.from(form.querySelectorAll("[data-menu-item]")).map((row) => ({
        key: row.dataset.menuKey || "",
        parent: row.querySelector("[data-menu-parent]")?.value || "",
        label: row.querySelector("[data-menu-label]")?.value.trim() || "",
        url: row.querySelector("[data-menu-url]")?.value.trim() || "",
      }))
      const output = form.querySelector("[data-menu-json]")
      if (output) output.value = JSON.stringify(items)
    })
  })

  document.addEventListener("change", (event) => {
    if (event.target.matches("[data-gallery-picker]")) updateGalleryPreview(event.target)
    if (event.target.matches("[data-menu-parent]")) refreshMenuParents(event.target.closest("[data-menu-builder]"))
    if (event.target.matches("[data-template-type], [data-subfield-type]")) {
      updateTemplateFields(event.target.closest("[data-template-field]"))
    }
  })

  document.addEventListener("input", (event) => {
    if (event.target.matches("[data-menu-label]")) refreshMenuParents(event.target.closest("[data-menu-builder]"))
  })

  document.addEventListener("change", async (event) => {
    const selector = event.target.closest("[data-template-select]")
    if (!selector) return
    const form = selector.closest("form")
    const container = form?.querySelector("[data-template-fields]")
    if (!container) return
    const previousTemplate = container.dataset.currentTemplate
    const hasValues = Array.from(container.querySelectorAll("input, textarea, select"))
      .some((field) => field.type === "checkbox" ? field.checked : Boolean(field.value))
    if (hasValues && previousTemplate && !window.confirm("Changing this template will replace its custom fields. Continue?")) {
      selector.value = previousTemplate
      return
    }
    container.dataset.currentTemplate = selector.value
    container.setAttribute("aria-busy", "true")
    try {
      const response = await fetch(`${container.dataset.endpoint}/${encodeURIComponent(selector.value)}/field-controls`, {
        credentials: "same-origin",
      })
      if (!response.ok) throw new Error(`Could not load template fields (HTTP ${response.status}).`)
      container.innerHTML = await response.text()
    } catch (error) {
      container.replaceChildren()
      const message = document.createElement("p")
      message.className = "notice error"
      message.setAttribute("role", "alert")
      message.textContent = error instanceof Error ? error.message : "Could not load template fields."
      container.append(message)
    } finally {
      container.removeAttribute("aria-busy")
    }
  })

  document.addEventListener("click", (event) => {
    const addVariation = event.target.closest("[data-add-product-variation]")
    if (addVariation) {
      const editor = addVariation.closest("[data-product-variations]")
      const list = editor?.querySelector("[data-variation-list]")
      const template = editor?.querySelector("template[data-product-variation-template]")
      if (!editor || !list || !template || list.querySelectorAll("[data-product-variation]").length >= 100) return
      const indexes = Array.from(list.querySelectorAll("[name]"))
        .map((field) => Number(field.name.match(/^variations\[(\d+)\]/)?.[1]))
        .filter(Number.isFinite)
      const index = indexes.length ? Math.max(...indexes) + 1 : 0
      const fragment = template.content.cloneNode(true)
      fragment.querySelectorAll("[name]").forEach((field) => {
        field.name = field.name.replaceAll("__ROW__", String(index))
      })
      list.append(fragment)
      return
    }
    const removeVariation = event.target.closest("[data-remove-product-variation]")
    if (removeVariation) {
      removeVariation.closest("[data-product-variation]")?.remove()
      return
    }
    const addMenuItem = event.target.closest("[data-add-menu-item]")
    const addCategoryLink = event.target.closest("[data-add-category-link]")
    const addPageLink = event.target.closest("[data-add-page-link]")
    if (addMenuItem || addCategoryLink || addPageLink) {
      const addLink = addCategoryLink || addPageLink
      const form = (addMenuItem || addLink).closest("[data-menu-builder]")
      const list = form?.querySelector("[data-menu-list]")
      const template = form?.querySelector("template[data-menu-template]")
      if (!form || !list || !template) return
      const fragment = template.content.cloneNode(true)
      const row = fragment.querySelector("[data-menu-item]")
      if (row) row.dataset.menuKey = `new-${Date.now()}-${++menuItemSequence}`
      if (row && addLink) {
        row.querySelector("[data-menu-label]").value = addLink.dataset.label || ""
        row.querySelector("[data-menu-url]").value = addLink.dataset.url || ""
      }
      list.append(fragment)
      refreshMenuParents(form)
      return
    }
    const removeMenuItem = event.target.closest("[data-remove-menu-item]")
    if (removeMenuItem) {
      const form = removeMenuItem.closest("[data-menu-builder]")
      removeMenuItem.closest("[data-menu-item]")?.remove()
      if (form) refreshMenuParents(form)
      return
    }
    const moveMenuUp = event.target.closest("[data-menu-up]")
    if (moveMenuUp) {
      const row = moveMenuUp.closest("[data-menu-item]")
      if (row?.previousElementSibling) row.parentElement.insertBefore(row, row.previousElementSibling)
      return
    }
    const moveMenuDown = event.target.closest("[data-menu-down]")
    if (moveMenuDown) {
      const row = moveMenuDown.closest("[data-menu-item]")
      if (row?.nextElementSibling) row.parentElement.insertBefore(row.nextElementSibling, row)
      return
    }

    const addField = event.target.closest("[data-add-template-field]")
    if (addField) {
      const form = addField.closest("form")
      const list = form?.querySelector("[data-template-field-list]")
      const template = form?.querySelector("template[data-template-field-template]")
      if (!form || !list || !template || list.querySelectorAll("[data-template-field]").length >= 20) return
      const indexes = Array.from(list.querySelectorAll("[data-template-field] input[name^='fields[']"))
        .map((input) => Number(input.name.match(/^fields\[(\d+)\]/)?.[1]))
        .filter(Number.isFinite)
      const index = indexes.length ? Math.max(...indexes) + 1 : 0
      const fragment = template.content.cloneNode(true)
      fragment.querySelectorAll("[name]").forEach((control) => {
        control.name = control.name.replaceAll("__FIELD__", String(index))
      })
      list.append(fragment)
      updateTemplateFields(list)
      return
    }
    const removeField = event.target.closest("[data-remove-template-field]")
    if (removeField) {
      const field = removeField.closest("[data-template-field]")
      field?.remove()
      return
    }
    const addSubfield = event.target.closest("[data-add-subfield]")
    if (addSubfield) {
      const field = addSubfield.closest("[data-template-field]")
      const list = field?.querySelector("[data-subfield-list]")
      const template = field?.querySelector("template[data-subfield-template]")
      if (!field || !list || !template) return
      const fragment = template.content.cloneNode(true)
      const index = list.querySelectorAll("[data-subfield-row]").length
      fragment.querySelectorAll("[name]").forEach((control) => {
        control.name = control.name.replace("__FIELD__", field.querySelector("[data-template-type]")?.name.match(/^fields\[(\d+)\]/)?.[1] || "0")
          .replace("__ROW__", String(index))
      })
      list.append(fragment)
      updateTemplateFields(field)
      return
    }
    const removeSubfield = event.target.closest("[data-remove-subfield]")
    if (removeSubfield) {
      const field = removeSubfield.closest("[data-template-field]")
      removeSubfield.closest("[data-subfield-row]")?.remove()
      if (field) updateTemplateFields(field)
      return
    }
    const addRow = event.target.closest("[data-add-repeater]")
    if (addRow) {
      const repeater = addRow.closest("[data-repeater]")
      const list = repeater?.querySelector("[data-repeater-list]")
      const template = repeater?.querySelector("template[data-repeater-template]")
      if (!repeater || !list || !template) return
      const fragment = template.content.cloneNode(true)
      const index = list.querySelectorAll("[data-repeater-row]").length
      fragment.querySelectorAll("[name]").forEach((field) => {
        field.name = field.name.replace("__ROW__", String(index))
      })
      list.append(fragment)
      return
    }
    const removeRow = event.target.closest("[data-remove-repeater]")
    if (removeRow) {
      const repeater = removeRow.closest("[data-repeater]")
      removeRow.closest("[data-repeater-row]")?.remove()
      const list = repeater?.querySelector("[data-repeater-list]")
      list?.querySelectorAll("[data-repeater-row]").forEach((row, index) => {
        row.querySelectorAll("[name]").forEach((field) => {
          field.name = field.name.replace(/(\[[^\]]+\])\[\d+\](?=\[[^\]]+\]$)/, `$1[${index}]`)
        })
      })
      return
    }

    const format = event.target.closest("[data-rich-format]")
    if (!format) return
    const editor = format.closest("[data-rich-editor]")?.querySelector("[data-rich-textarea]")
    if (!editor) return
    const start = editor.selectionStart
    const end = editor.selectionEnd
    const selected = editor.value.slice(start, end)
    const kind = format.dataset.richFormat
    const insertion = kind === "bold"
      ? `**${selected || "bold text"}**`
      : kind === "italic"
        ? `*${selected || "italic text"}*`
        : `[${selected || "link text"}](https://example.com)`
    editor.setRangeText(insertion, start, end, "select")
    editor.focus()
  })

  document.addEventListener("change", (event) => {
    const paymentQrPicker = event.target.closest("[data-payment-qr-picker]")
    if (paymentQrPicker) {
      const label = paymentQrPicker.closest("label")
      const target = label?.querySelector('input[name="qrImage"]')
      const preview = label?.querySelector("[data-payment-qr-preview]")
      if (target && paymentQrPicker.value) target.value = paymentQrPicker.value
      if (preview && paymentQrPicker.value) {
        preview.src = paymentQrPicker.value
        preview.hidden = false
      }
      return
    }
    const mediaType = event.target.closest("[data-media-type-select]")
    if (mediaType) updateHomepageMediaPreview(mediaType.closest("[data-homepage-slide]"))

    const picker = event.target.closest("[data-media-picker]")
    if (!picker) return
    const homepageSlide = picker.closest("[data-homepage-slide]")
    if (homepageSlide) {
      const target = homepageSlide.querySelector("[data-media-url]")
      const type = homepageSlide.querySelector("[data-media-type-select]")
      const selected = picker.selectedOptions[0]
      if (target && picker.value) target.value = picker.value
      if (type && selected?.dataset.mediaType) type.value = selected.dataset.mediaType
      updateHomepageMediaPreview(homepageSlide)
      return
    }
    const section = picker.closest("[data-section-item]")
    const mediaLabel = picker.closest("label")
    const repeated = picker.closest("[data-repeater-row]")
    const target = picker.dataset.target && !repeated
      ? document.querySelector(picker.dataset.target)
      : repeated
        ? mediaLabel?.querySelector('input:not([type="checkbox"])')
        : section?.querySelector('input[data-content-key="url"][data-for-types~="image"]')
    const preview = picker.dataset.preview && !repeated
      ? document.querySelector(picker.dataset.preview)
      : repeated
        ? mediaLabel?.querySelector(".image-preview")
        : section?.querySelector("[data-image-preview]")
    if (target && picker.value) target.value = picker.value
    if (preview && picker.value) {
      preview.src = picker.value
      preview.hidden = false
    }
  })

  document.addEventListener("input", (event) => {
    const field = event.target
    const homepageSlide = field.closest("[data-homepage-slide]")
    if (homepageSlide && field.matches("[data-media-url]")) {
      updateHomepageMediaPreview(homepageSlide)
      return
    }
    if (!field.matches('input[name="featuredImage"], input[name="image"], input[data-content-key="url"]')) return
    const section = field.closest("[data-section-item]")
    const preview = section?.querySelector("[data-image-preview]") || field.closest("label")?.querySelector(".image-preview")
    if (preview && field.value.trim()) {
      preview.src = field.value.trim()
      preview.hidden = false
    }
  })

  document.querySelectorAll("[data-section-builder]").forEach((builder) => {
    const list = builder.querySelector("[data-section-list]")
    const template = builder.querySelector("template[data-section-template]")
    const form = builder.closest("form")
    if (!list || !template || !form) return

    builder.querySelector("[data-add-section]")?.addEventListener("click", () => {
      list.append(template.content.cloneNode(true))
      updateSections()
    })

    list.addEventListener("click", (event) => {
      const button = event.target.closest("[data-remove-section]")
      if (!button) return
      button.closest("[data-section-item]")?.remove()
      updateSections()
    })

    const updateSections = () => {
      list.querySelectorAll("[data-section-item]").forEach((item, index) => {
        const type = item.querySelector("[data-section-type]")?.value || "text"
        item.querySelectorAll("[data-for-types]").forEach((field) => {
          const allowed = field.dataset.forTypes.split(" ").filter(Boolean)
          field.closest("[data-field-wrap]")?.toggleAttribute("hidden", allowed.length > 0 && !allowed.includes(type))
        })
        const sort = item.querySelector("[data-section-sort]")
        if (sort) sort.value = String(index)
        const imageUrl = item.querySelector('input[data-content-key="url"][data-for-types~="image"]')?.value.trim()
        const preview = item.querySelector("[data-image-preview]")
        if (imageUrl && preview) {
          preview.src = imageUrl
          preview.hidden = false
        } else if (preview) {
          preview.hidden = true
        }
      })
    }

    const serialize = () => {
      const sections = Array.from(list.querySelectorAll("[data-section-item]")).map((item, sortOrder) => {
        const content = {}
        item.querySelectorAll("[data-content-key]").forEach((field) => {
          if (field.closest("[data-field-wrap]")?.hidden) return
          const value = field.type === "checkbox" ? field.checked : field.value.trim()
          if (value !== "" && value !== false) content[field.dataset.contentKey] = value
        })
        return {
          type: item.querySelector("[data-section-type]")?.value || "text",
          label: item.querySelector("[data-section-label]")?.value.trim() || "",
          content,
          sortOrder,
          enabled: true,
        }
      })
      const output = form.querySelector("[data-sections-json]")
      if (output) output.value = JSON.stringify(sections)
    }

    list.addEventListener("change", updateSections)
    list.addEventListener("input", updateSections)
    form.addEventListener("submit", serialize)
    updateSections()
  })
})
