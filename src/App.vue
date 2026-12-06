<script setup>
import { computed, onMounted, ref } from 'vue'

const apiUrl = 'http://localhost:8000/api/'
const catalog = ref(null)
const loading = ref(true)
const bookingLoading = ref(false)
const errorMessage = ref('')
const bookingError = ref('')
const bookingSuccess = ref('')
const filtersOpen = ref(true)
const searchQuery = ref('')
const selectedCategory = ref('')
const priceFrom = ref('')
const priceTo = ref('')
const cart = ref([])
const customerName = ref('')
const customerPhone = ref('')
const bookingDate = ref('')

const today = new Date()
const minBookingDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`

const selectedDateIsBooked = computed(() => (
  Boolean(bookingDate.value)
  && (catalog.value?.bookedDates ?? []).includes(bookingDate.value)
))

const cartTotal = computed(() => cart.value.reduce((sum, service) => sum + service.price, 0))

const filteredCategories = computed(() => {
  if (!catalog.value) return []

  const query = searchQuery.value.trim().toLocaleLowerCase('uk')
  const lowerPrice = priceFrom.value === '' ? null : Number(priceFrom.value)
  const upperPrice = priceTo.value === '' ? null : Number(priceTo.value)

  return catalog.value.categories
    .filter(category => !selectedCategory.value || category.title === selectedCategory.value)
    .map(category => ({
      ...category,
      services: category.services.filter(service => {
        const matchesSearch = !query || service.name.toLocaleLowerCase('uk').includes(query)
        const matchesLowerPrice = lowerPrice === null || service.price >= lowerPrice
        const matchesUpperPrice = upperPrice === null || service.price <= upperPrice
        return matchesSearch && matchesLowerPrice && matchesUpperPrice
      }),
    }))
    .filter(category => category.services.length > 0)
})

const filteredServiceCount = computed(() => filteredCategories.value.reduce(
  (count, category) => count + category.services.length,
  0,
))

function isValidCatalog(data) {
  return data !== null
    && typeof data === 'object'
    && !Array.isArray(data)
    && typeof data.name === 'string'
    && data.name.trim().length > 0
    && typeof data.description === 'string'
    && data.description.trim().length > 0
    && Array.isArray(data.bookedDates)
    && data.bookedDates.every(date => typeof date === 'string')
    && Array.isArray(data.categories)
    && data.categories.length > 0
    && data.categories.every(category => (
      category !== null
      && typeof category === 'object'
      && typeof category.title === 'string'
      && category.title.trim().length > 0
      && Array.isArray(category.services)
      && category.services.every(service => (
        service !== null
        && typeof service === 'object'
        && Number.isInteger(service.id)
        && typeof service.name === 'string'
        && service.name.trim().length > 0
        && Number.isInteger(service.price)
        && service.price >= 0
        && typeof service.image === 'string'
        && service.image.startsWith('/services/')
      ))
    ))
}

async function requestCatalog() {
  loading.value = true
  errorMessage.value = ''

  try {
    let response

    try {
      response = await fetch(apiUrl, {
        method: 'GET',
        headers: { Accept: 'application/json' },
      })
    } catch {
      throw new Error('Не вдалося з’єднатися із сервером. Перевірте, чи запущено API на localhost:8000.')
    }

    if (!response.ok) {
      throw new Error(`Сервер повернув помилку HTTP ${response.status}. Спробуйте оновити каталог пізніше.`)
    }

    let data

    try {
      data = await response.json()
    } catch {
      throw new Error('Сервер надіслав некоректний JSON. Дані каталогу не вдалося прочитати.')
    }

    if (!isValidCatalog(data)) {
      throw new Error('Структура відповіді API некоректна: очікуються назва студії, опис і категорії послуг.')
    }

    catalog.value = data
  } catch (error) {
    errorMessage.value = error instanceof Error
      ? error.message
      : 'Сталася неочікувана помилка під час завантаження каталогу.'
  } finally {
    loading.value = false
  }
}

function addToCart(service, categoryTitle) {
  if (cart.value.some(item => item.id === service.id)) return

  cart.value.push({ ...service, categoryTitle })
  bookingError.value = ''
  bookingSuccess.value = ''
}

function removeFromCart(serviceId) {
  cart.value = cart.value.filter(service => service.id !== serviceId)
  bookingError.value = ''
  bookingSuccess.value = ''
}

function resetFilters() {
  searchQuery.value = ''
  selectedCategory.value = ''
  priceFrom.value = ''
  priceTo.value = ''
}

async function submitBooking() {
  bookingError.value = ''
  bookingSuccess.value = ''

  if (!cart.value.length) {
    bookingError.value = 'Спочатку додайте послугу до кошика.'
    return
  }

  if (selectedDateIsBooked.value) {
    bookingError.value = 'Ця дата вже зайнята. Будь ласка, оберіть інший день.'
    return
  }

  bookingLoading.value = true

  try {
    let response

    try {
      response = await fetch(apiUrl, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
        },
        body: JSON.stringify({
          date: bookingDate.value,
          name: customerName.value.trim(),
          phone: customerPhone.value.trim(),
          serviceIds: cart.value.map(service => service.id),
        }),
      })
    } catch {
      throw new Error('Не вдалося з’єднатися із сервером. Перевірте, чи запущено API на localhost:8000.')
    }

    let data
    try {
      data = await response.json()
    } catch {
      throw new Error('Сервер надіслав некоректну JSON-відповідь. Запис не вдалося перевірити.')
    }

    if (response.status === 409) {
      if (Array.isArray(data.bookedDates)) {
        catalog.value = { ...catalog.value, bookedDates: data.bookedDates }
      }
      throw new Error(data.error || 'Ця дата вже зайнята. Будь ласка, оберіть інший день.')
    }

    if (!response.ok) {
      throw new Error(data.error || `Сервер повернув помилку HTTP ${response.status}.`)
    }

    if (!Array.isArray(data.bookedDates) || typeof data.message !== 'string') {
      throw new Error('Структура відповіді сервера некоректна. Оновіть сторінку та перевірте статус запису.')
    }

    catalog.value = { ...catalog.value, bookedDates: data.bookedDates }
    bookingSuccess.value = data.message
    cart.value = []
    customerName.value = ''
    customerPhone.value = ''
    bookingDate.value = ''
  } catch (error) {
    bookingError.value = error instanceof Error
      ? error.message
      : 'Не вдалося оформити запис. Спробуйте ще раз.'
  } finally {
    bookingLoading.value = false
  }
}

onMounted(() => {
  requestCatalog()
})
</script>

<template>
  <div class="page-shell">
    <header class="site-header">
      <div class="brand-lockup" aria-label="VERIA Beauty Studio">
        <span class="brand-name">VERIA</span>
        <span class="brand-divider" aria-hidden="true"></span>
        <span class="brand-descriptor">Beauty Studio</span>
      </div>

      <button
        class="refresh-button"
        type="button"
        :disabled="loading"
        :aria-busy="loading"
        @click="requestCatalog"
      >
        <span>{{ loading ? 'Оновлюємо каталог' : 'Оновити каталог' }}</span>
        <span v-if="loading" class="button-spinner" aria-hidden="true"></span>
        <span v-else class="refresh-icon" aria-hidden="true">↻</span>
      </button>
    </header>

    <main class="main-content">
      <section class="welcome-band" aria-labelledby="studio-title">
        <div class="welcome-copy">
          <p class="welcome-kicker">VERIA <span aria-hidden="true">•</span> BEAUTY STUDIO</p>
          <h1 id="studio-title">{{ catalog?.name || 'VERIA • Beauty Studio' }}</h1>
          <p v-if="catalog" class="welcome-description">{{ catalog.description }}</p>
          <p v-else-if="loading" class="welcome-description" role="status">Завантажуємо інформацію про студію…</p>
        </div>
        <div class="welcome-mark" aria-hidden="true">
          <span class="mark-letter">V</span>
          <span class="mark-caption">BEAUTY<br>STUDIO</span>
        </div>
      </section>

      <div class="booking-layout">
        <section id="services" class="services-section" aria-labelledby="services-title">
          <div class="section-heading">
            <div>
              <p class="section-kicker">НАПРЯМИ СТУДІЇ</p>
              <h2 id="services-title">Послуги</h2>
            </div>
            <p v-if="catalog" class="category-total">
              <span>{{ filteredServiceCount }}</span> з {{ catalog.categories.reduce((count, category) => count + category.services.length, 0) }} послуг
            </p>
          </div>

          <p v-if="catalog && loading" class="refresh-status" role="status" aria-live="polite">
            Оновлюємо каталог…
          </p>
          <p v-if="catalog && errorMessage" class="inline-error" role="alert">{{ errorMessage }}</p>

          <div v-if="catalog" class="filter-panel">
            <button
              class="filter-toggle"
              type="button"
              :aria-expanded="filtersOpen"
              aria-controls="service-filters"
              @click="filtersOpen = !filtersOpen"
            >
              <span class="filter-toggle-copy"><span class="filter-symbol" aria-hidden="true">⌕</span> Фільтри</span>
              <span class="filter-chevron" :class="{ 'is-open': filtersOpen }" aria-hidden="true">⌄</span>
            </button>

            <div v-if="filtersOpen" id="service-filters" class="filter-controls">
              <label class="filter-field search-field">
                <span>Пошук послуги</span>
                <input v-model="searchQuery" type="search" placeholder="Наприклад, манікюр" autocomplete="off">
              </label>
              <label class="filter-field category-field">
                <span>Категорія</span>
                <select v-model="selectedCategory">
                  <option value="">Усі категорії</option>
                  <option v-for="category in catalog.categories" :key="category.title" :value="category.title">
                    {{ category.title }}
                  </option>
                </select>
              </label>
              <label class="filter-field price-field">
                <span>Ціна від, грн</span>
                <input v-model="priceFrom" type="number" min="0" inputmode="numeric" placeholder="0">
              </label>
              <label class="filter-field price-field">
                <span>Ціна до, грн</span>
                <input v-model="priceTo" type="number" min="0" inputmode="numeric" placeholder="Без межі">
              </label>
              <button class="reset-filters" type="button" @click="resetFilters">Скинути</button>
            </div>
          </div>

          <div v-if="catalog" class="catalog-content">
            <section
              v-for="(category, index) in filteredCategories"
              :key="category.title"
              class="service-category"
              :aria-labelledby="`category-${index}`"
            >
              <div class="category-heading">
                <span class="category-index">0{{ catalog.categories.findIndex(item => item.title === category.title) + 1 }}</span>
                <h3 :id="`category-${index}`">{{ category.title }}</h3>
                <span class="category-rule" aria-hidden="true"></span>
              </div>
              <div class="service-grid">
                <article v-for="service in category.services" :key="service.id" class="service-card">
                  <div class="service-photo-wrap">
                    <img class="service-photo" :src="service.image" :alt="service.name" loading="lazy">
                    <span class="service-category-label">{{ category.title }}</span>
                  </div>
                  <div class="service-card-content">
                    <h4>{{ service.name }}</h4>
                    <div class="service-card-footer">
                      <p class="service-price">{{ service.price.toLocaleString('uk-UA') }} <span>грн</span></p>
                      <button
                        class="add-button"
                        type="button"
                        :disabled="cart.some(item => item.id === service.id)"
                        :aria-label="cart.some(item => item.id === service.id) ? `${service.name} вже у кошику` : `Додати послугу: ${service.name}`"
                        @click="addToCart(service, category.title)"
                      >
                        <span>{{ cart.some(item => item.id === service.id) ? 'Додано' : 'До кошика' }}</span>
                        <span aria-hidden="true">{{ cart.some(item => item.id === service.id) ? '✓' : '+' }}</span>
                      </button>
                    </div>
                  </div>
                </article>
              </div>
            </section>

            <div v-if="filteredServiceCount === 0" class="empty-results">
              <p>За цими умовами послуг не знайдено.</p>
              <button class="reset-filters" type="button" @click="resetFilters">Скинути фільтри</button>
            </div>
          </div>

          <div v-else-if="loading" class="catalog-state" role="status" aria-live="polite">
            <span class="state-spinner" aria-hidden="true"></span>
            <p>Завантажуємо каталог послуг…</p>
          </div>

          <div v-else class="catalog-error" role="alert">
            <p class="error-title">Каталог тимчасово недоступний</p>
            <p>{{ errorMessage }}</p>
            <button class="retry-button" type="button" :disabled="loading" @click="requestCatalog">
              Спробувати ще раз
            </button>
          </div>
        </section>

        <aside class="booking-panel" aria-labelledby="booking-title">
          <div class="booking-panel-heading">
            <div>
              <p class="section-kicker">ВАШ ВИБІР</p>
              <h2 id="booking-title">Кошик</h2>
            </div>
            <span class="cart-count">{{ cart.length }}</span>
          </div>

          <div v-if="cart.length" class="cart-list">
            <article v-for="item in cart" :key="item.id" class="cart-item">
              <div class="cart-item-copy">
                <p class="cart-item-category">{{ item.categoryTitle }}</p>
                <h3>{{ item.name }}</h3>
                <p class="cart-item-price">{{ item.price.toLocaleString('uk-UA') }} грн</p>
              </div>
              <button class="remove-button" type="button" :aria-label="`Видалити ${item.name} з кошика`" @click="removeFromCart(item.id)">
                <span aria-hidden="true">×</span>
              </button>
            </article>
          </div>
          <p v-else class="cart-empty">Додайте послуги з каталогу, щоб оформити запис.</p>

          <div class="cart-total">
            <span>Разом</span>
            <strong>{{ cartTotal.toLocaleString('uk-UA') }} <span>грн</span></strong>
          </div>

          <form class="booking-form" @submit.prevent="submitBooking">
            <p class="form-heading">Дані для запису</p>
            <label class="form-field">
              <span>Ім’я</span>
              <input v-model="customerName" type="text" name="name" autocomplete="name" maxlength="120" required placeholder="Ваше ім’я">
            </label>
            <label class="form-field">
              <span>Телефон</span>
              <input v-model="customerPhone" type="tel" name="phone" autocomplete="tel" maxlength="40" required placeholder="Номер телефону">
            </label>
            <label class="form-field">
              <span>Дата запису</span>
              <input v-model="bookingDate" type="date" name="date" :min="minBookingDate" required :aria-invalid="selectedDateIsBooked" aria-describedby="date-hint">
            </label>
            <p id="date-hint" class="date-hint" :class="{ 'date-hint-error': selectedDateIsBooked }" aria-live="polite">
              {{ selectedDateIsBooked ? 'Ця дата вже зайнята. Оберіть іншу дату.' : 'Обрана дата буде перевірена перед оформленням.' }}
            </p>
            <p v-if="bookingError" class="booking-message booking-message-error" role="alert">{{ bookingError }}</p>
            <p v-if="bookingSuccess" class="booking-message booking-message-success" role="status">{{ bookingSuccess }}</p>
            <button class="submit-booking" type="submit" :disabled="bookingLoading || !cart.length">
              <span>{{ bookingLoading ? 'Оформлюємо запис…' : 'Оформити запис' }}</span>
              <span v-if="bookingLoading" class="button-spinner" aria-hidden="true"></span>
              <span v-else aria-hidden="true">→</span>
            </button>
          </form>
        </aside>
      </div>
    </main>

    <footer class="site-footer">
      <span>VERIA • Beauty Studio</span>
      <span>Каталог послуг</span>
    </footer>
  </div>
</template>
