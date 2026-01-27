<script setup>
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue';
import { 
    CheckCircleIcon, 
    ExclamationTriangleIcon, 
    XMarkIcon, 
    ExclamationCircleIcon 
} from '@heroicons/vue/24/outline';

const props = defineProps({
    show: Boolean,
    show: Boolean,
    results: Object // { score, total_filled, breakdown: [] }
});

const emit = defineEmits(['close']);
</script>

<template>
  <TransitionRoot as="template" :show="show">
    <Dialog as="div" class="relative z-50" @close="emit('close')">
      <TransitionChild as="template" enter="ease-out duration-300" enter-from="opacity-0" enter-to="opacity-100" leave="ease-in duration-200" leave-from="opacity-100" leave-to="opacity-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" />
      </TransitionChild>

      <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
        <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
          <TransitionChild as="template" enter="ease-out duration-300" enter-from="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" enter-to="opacity-100 translate-y-0 sm:scale-100" leave="ease-in duration-200" leave-from="opacity-100 translate-y-0 sm:scale-100" leave-to="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
            <DialogPanel class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-2xl">
              
              <!-- Header -->
              <div class="bg-gray-50 px-4 py-4 sm:px-6 flex justify-between items-center border-b border-gray-100">
                  <DialogTitle as="h3" class="text-lg font-bold leading-6 text-gray-900">
                    Generation Scorecard
                  </DialogTitle>
                  <button @click="emit('close')" class="text-gray-400 hover:text-gray-500">
                    <XMarkIcon class="w-6 h-6"/>
                  </button>
              </div>

              <!-- Body -->
              <div class="px-6 py-6 max-h-[70vh] overflow-y-auto">
                  
                  <!-- Top Card: Score -->
                  <div class="flex items-center justify-between p-6 rounded-2xl mb-6 shadow-sm border border-gray-100"
                    :class="results?.score === 100 ? 'bg-green-50' : 'bg-orange-50'"
                  >
                      <div>
                          <p class="text-sm font-bold uppercase tracking-widest text-gray-500 mb-1">Coverage Score</p>
                          <h2 class="text-4xl font-black" :class="results?.score === 100 ? 'text-green-600' : 'text-orange-600'">
                              {{ results?.score || 0 }}%
                          </h2>
                      </div>
                      <div class="text-right">
                          <p class="text-gray-600 font-medium">
                              <span class="font-bold text-gray-900">{{ results?.total_filled }}</span> 
                              slots filled
                          </p>
                      </div>
                  </div>

                  <!-- Breakdown List -->
                  <h4 class="font-bold text-gray-800 mb-3 ml-1 text-sm uppercase">Subject Breakdown</h4>
                  <div class="space-y-3">
                      <div v-for="(item, idx) in results?.breakdown || []" :key="idx" 
                          class="flex items-center justify-between p-3 rounded-xl border transition-all"
                          :class="item.status !== 'success' ? 'bg-red-50 border-red-100' : 'bg-white border-gray-100 hover:border-gray-200'"
                      >
                          <div class="flex items-center gap-3">
                                <div class="flex-shrink-0">
                                    <template v-if="item.status === 'success'">
                                        <CheckCircleIcon class="w-6 h-6 text-green-500" />
                                    </template>
                                    <template v-else>
                                        <ExclamationCircleIcon class="w-6 h-6 text-red-500" />
                                    </template>
                                </div>
                                <div>
                                    <p class="font-bold text-gray-900 text-sm">{{ item.subject }}</p>
                                    <p class="text-xs text-gray-500">{{ item.teacher }}</p>
                                </div>
                          </div>

                          <div class="text-right">
                              <p class="font-bold text-sm" :class="item.status !== 'success' ? 'text-red-600' : 'text-green-600'">
                                  {{ item.assigned }} / {{ item.requested }}
                              </p>
                              <p v-if="item.status !== 'success'" class="text-[10px] uppercase font-bold text-red-500 tracking-wide">
                                  {{ item.reason }}
                              </p>
                          </div>
                      </div>
                  </div>
              </div>

              <!-- Footer -->
              <div class="bg-gray-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6 border-t border-gray-100">
                <button type="button" class="w-full inline-flex justify-center rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2 sm:w-auto transition-colors" @click="emit('close')">
                    Close Scorecard
                </button>
              </div>
            </DialogPanel>
          </TransitionChild>
        </div>
      </div>
    </Dialog>
  </TransitionRoot>
</template>
