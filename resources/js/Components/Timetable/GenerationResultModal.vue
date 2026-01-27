<script setup>
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue';
import { CheckCircleIcon, ExclamationTriangleIcon, XMarkIcon } from '@heroicons/vue/24/outline';

const props = defineProps({
    show: Boolean,
    report: Array, // [{ subject, teacher, requested, assigned, status, reason }]
    stats: Object // { allocated, total }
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
                  <DialogTitle as="h3" class="text-base font-semibold leading-6 text-gray-900 flex items-center">
                    <span v-if="stats?.allocated === stats?.total" class="flex items-center text-green-600">
                        <CheckCircleIcon class="w-6 h-6 mr-2" />
                        Generation Successful
                    </span>
                    <span v-else class="flex items-center text-orange-600">
                        <ExclamationTriangleIcon class="w-6 h-6 mr-2" />
                        Completed with Warnings
                    </span>
                  </DialogTitle>
                  <button @click="emit('close')" class="text-gray-400 hover:text-gray-500">
                    <XMarkIcon class="w-5 h-5"/>
                  </button>
              </div>

              <!-- Body -->
              <div class="px-4 py-5 sm:p-6 max-h-[60vh] overflow-y-auto">
                  <div class="mb-4 flex items-center justify-between bg-gray-50 p-3 rounded-lg border border-gray-200">
                      <span class="text-sm font-medium text-gray-600">Total Slots Filled:</span>
                      <span class="text-lg font-bold" :class="stats?.allocated === stats?.total ? 'text-green-600' : 'text-orange-600'">
                          {{ stats?.allocated }} / {{ stats?.total }}
                      </span>
                  </div>

                  <table class="min-w-full divide-y divide-gray-200">
                      <thead class="bg-gray-50">
                          <tr>
                              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Subject</th>
                              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Teacher</th>
                              <th class="px-3 py-2 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Details</th>
                          </tr>
                      </thead>
                      <tbody class="bg-white divide-y divide-gray-200">
                          <tr v-for="(item, idx) in report" :key="idx" :class="item.status === 'success' ? '' : 'bg-red-50'">
                              <td class="px-3 py-2 text-sm font-medium text-gray-900">{{ item.subject }}</td>
                              <td class="px-3 py-2 text-sm text-gray-500">{{ item.teacher }}</td>
                              <td class="px-3 py-2 text-center">
                                  <span v-if="item.status === 'success'" class="inline-flex items-center rounded-full bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">
                                      {{ item.assigned }}/{{ item.requested }}
                                  </span>
                                  <span v-else class="inline-flex items-center rounded-full bg-red-50 px-2 py-1 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-600/20">
                                      {{ item.assigned }}/{{ item.requested }}
                                  </span>
                              </td>
                              <td class="px-3 py-2 text-xs text-gray-500">
                                  <span v-if="item.status === 'success'" class="text-green-600 flex items-center">
                                      <CheckCircleIcon class="w-4 h-4 mr-1"/> OK
                                  </span>
                                  <span v-else class="text-red-600 font-bold">
                                      {{ item.reason }}
                                  </span>
                              </td>
                          </tr>
                      </tbody>
                  </table>
              </div>

              <!-- Footer -->
              <div class="bg-gray-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
                <button type="button" class="mt-3 inline-flex w-full justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 sm:mt-0 sm:w-auto" @click="emit('close')">Close</button>
              </div>
            </DialogPanel>
          </TransitionChild>
        </div>
      </div>
    </Dialog>
  </TransitionRoot>
</template>
