<script setup>
import { computed } from 'vue';
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue';
import { 
    CheckCircleIcon, 
    ExclamationTriangleIcon, 
    XMarkIcon, 
    ExclamationCircleIcon,
    SparklesIcon
} from '@heroicons/vue/24/outline';

const props = defineProps({
    show: Boolean,
    results: Object, // { score, total_filled, breakdown: [] }
    changes: Array, // [{ subject, count }]
    preGenCounts: Object // { 'Subject_Teacher': count }
});

const emit = defineEmits(['close']);

const sortedItems = computed(() => {
    const items = props.results?.breakdown || [];
    // Sort: Critical (not success) first, then Success
    return [...items].sort((a, b) => {
        if (a.status !== 'success' && b.status === 'success') return -1;
        if (a.status === 'success' && b.status !== 'success') return 1;
        return 0; // Maintain original order otherwise
    });
});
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
            <DialogPanel class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-5xl">
              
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
                  
                  <!-- Critical Issues (Gap Finding Failures) -->
                  <div v-if="results?.unresolvedConflicts?.length > 0" class="mb-6 bg-red-50 border-l-4 border-red-500 p-4 rounded-md shadow-sm">
                      <div class="flex">
                          <div class="flex-shrink-0">
                              <ExclamationCircleIcon class="h-5 w-5 text-red-500" aria-hidden="true" />
                          </div>
                          <div class="ml-3">
                              <h3 class="text-sm font-bold text-red-800">⚠️ Unable to achieve 100% Coverage</h3>
                              <div class="mt-2 text-sm text-red-700">
                                  <p class="mb-2 font-medium">The following slots could not be filled because all allocated teachers are busy:</p>
                                  <ul role="list" class="list-disc pl-5 space-y-1">
                                      <li v-for="(conflict, cIdx) in results.unresolvedConflicts" :key="cIdx">
                                          <span class="font-bold">{{ conflict.day }} @ {{ conflict.time }}</span> 
                                          <span class="text-xs opacity-75"> - {{ conflict.reason }}</span>
                                      </li>
                                  </ul>
                                  <p class="mt-3 text-xs italic font-bold">Suggestion: Please combine classes for this period or assign a 'Library/Free' period manually.</p>
                              </div>
                          </div>
                      </div>
                  </div>

                  <!-- New Additions (Delta Report) -->
                  <div v-if="changes?.length > 0" class="mb-6 bg-green-900 rounded-xl p-4 text-white shadow-lg relative overflow-hidden">
                      <div class="absolute top-0 right-0 -mt-4 -mr-4 w-24 h-24 bg-white opacity-5 rounded-full blur-xl"></div>
                      
                      <h4 class="font-bold text-sm uppercase flex items-center mb-2 text-green-100">
                          <SparklesIcon class="w-5 h-5 mr-1 text-yellow-300"/> Optimization Complete
                      </h4>
                      <div class="text-sm">
                          We successfully added:
                          <div class="flex flex-wrap gap-2 mt-2">
                              <span v-for="(change, cIdx) in changes" :key="cIdx" 
                                  class="inline-flex items-center px-2.5 py-1 rounded-lg bg-green-800 border border-green-700 font-bold text-xs"
                              >
                                  +{{ change.count }} {{ change.subject }}
                              </span>
                          </div>
                      </div>
                  </div>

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

                  <!-- New Table View -->
                  <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 rounded-lg mt-6">
                    <table class="min-w-full divide-y divide-gray-300">
                      <thead class="bg-gray-50">
                        <tr>
                          <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-6 w-1/3">Subject / Teacher</th>
                          <th scope="col" class="px-3 py-3.5 text-center text-sm font-semibold text-gray-900">Progress</th>
                          <th scope="col" class="px-3 py-3.5 text-center text-sm font-semibold text-gray-900">Recent Activity</th>
                          <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-gray-900 w-1/3">Status & Insight</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-for="(item, idx) in sortedItems" :key="idx" :class="item.status === 'success' ? 'bg-green-50/50' : 'bg-orange-50/50'">
                          
                          <!-- Subject / Teacher -->
                          <td class="py-4 pl-4 pr-3 sm:pl-6">
                              <div class="flex flex-col">
                                  <span class="text-sm font-bold text-gray-900">{{ item.subject }}</span>
                                  <span class="text-xs text-gray-500">{{ item.teacher }}</span>
                              </div>
                          </td>

                          <!-- Progress (Assigned / Requested) -->
                          <td class="whitespace-nowrap px-3 py-4 text-center">
                              <span class="text-lg font-bold" :class="item.status === 'success' ? 'text-green-700' : 'text-orange-600'">
                                  {{ item.assigned }}
                              </span>
                              <span class="text-xs text-gray-400 font-medium mx-1">/</span>
                              <span class="text-sm text-gray-600 font-medium">{{ item.requested }}</span>
                              
                              <span v-if="item.assigned > item.requested" class="ml-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                  +{{ item.assigned - item.requested }} Extra ⚡
                              </span>
                          </td>
                          
                          <!-- Recent Activity Column -->
                          <td class="whitespace-nowrap px-3 py-4 text-sm text-center">
                              <span 
                                v-if="(item.assigned - (preGenCounts[`${item.subject}_${item.teacher}`] || 0)) > 0" 
                                class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-1 text-xs font-bold text-blue-700 ring-1 ring-inset ring-blue-700/10"
                              >
                                  +{{ item.assigned - (preGenCounts[`${item.subject}_${item.teacher}`] || 0) }} Added ⚡
                              </span>
                              <span 
                                v-else-if="(item.assigned - (preGenCounts[`${item.subject}_${item.teacher}`] || 0)) < 0" 
                                class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-700"
                              >
                                  {{ item.assigned - (preGenCounts[`${item.subject}_${item.teacher}`] || 0) }} Lost
                              </span>
                              <span v-else class="text-gray-400 font-medium">-</span>
                          </td>

                          <!-- Status & Insight -->
                          <td class="px-3 py-4 text-sm text-gray-500">
                              <div v-if="item.assigned > item.requested" class="flex flex-col items-start gap-1">
                                    <span class="inline-flex items-center rounded-md bg-blue-50 px-2 py-1 text-xs font-bold text-blue-700 ring-1 ring-inset ring-blue-700/20">
                                        <SparklesIcon class="w-4 h-4 mr-1" /> Bonus Class Added
                                    </span>
                                    <span class="text-xs text-blue-600 font-medium leading-tight">
                                        +{{ item.assigned - item.requested }} Extra Slot{{ (item.assigned - item.requested) > 1 ? 's' : '' }}
                                    </span>
                              </div>
                              <span v-else-if="item.status === 'success'" class="inline-flex items-center rounded-md bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">
                                <CheckCircleIcon class="w-4 h-4 mr-1" /> Fully Allocated
                              </span>
                              <div v-else class="flex flex-col items-start gap-1">
                                <span class="inline-flex items-center rounded-md bg-red-50 px-2 py-1 text-xs font-bold text-red-700 ring-1 ring-inset ring-red-600/20">
                                    <ExclamationTriangleIcon class="w-4 h-4 mr-1" /> Missing {{ item.requested - item.assigned }} Slots
                                </span>
                                <span class="text-xs text-red-600 font-medium leading-tight">
                                    {{ item.reason }}
                                </span>
                              </div>
                          </td>
                        </tr>
                      </tbody>
                    </table>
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
