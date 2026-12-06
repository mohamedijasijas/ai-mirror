import { tr, useLocale, localeTag } from "../../i18n/react";
import React from 'react';
export function ErrorBox({
  error
}) {
  useLocale();
  return error ? <div className="account-error" role="alert">{tr(error.message)}{Object.entries(error.errors || {}).map(([key, values]) => <div key={key}>{Array.isArray(values) ? values.map(value=>tr(value)).join(' ') : values}</div>)}</div> : null;
}
