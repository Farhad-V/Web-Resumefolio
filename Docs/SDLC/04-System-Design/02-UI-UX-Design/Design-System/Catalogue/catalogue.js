"use strict";
const appearance = document.getElementById("appearance");
appearance.addEventListener("change", () => {
  document.documentElement.dataset.theme = appearance.value;
});
